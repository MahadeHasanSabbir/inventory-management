<?php

namespace App\Billing\Gateways;

use App\Billing\BillingException;
use App\Billing\BillingService;
use App\Billing\Contracts\BillingGateway;
use App\Billing\Models\BillingInvoice;
use App\Billing\Models\Subscription;
use App\Billing\Plan;
use App\Billing\Stripe\StripeApi;
use App\Enums\BillingInterval;
use App\Enums\BillingInvoiceStatus;
use App\Enums\SubscriptionStatus;
use App\Models\Company;
use App\Models\User;
use Brick\Money\Money;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Stripe\Exception\SignatureVerificationException;
use Stripe\Webhook;
use Symfony\Component\HttpFoundation\Response;
use UnexpectedValueException;

/**
 * Stripe Billing: Checkout in subscription mode, renewals and retries at
 * Stripe, and webhooks that keep the subscription here in step. Prices are
 * sent inline (price_data) from config/plans.php, so nothing has to be set
 * up in the Stripe dashboard besides the webhook.
 */
final class StripeGateway implements BillingGateway
{
    private const string CURRENCY = 'USD';

    public function __construct(private readonly StripeApi $stripe) {}

    public function checkout(Subscription $subscription, Plan $plan, BillingInterval $interval, User $user): string
    {
        $company = $subscription->company;
        $metadata = $this->metadata($subscription, $plan, $interval);

        $session = $this->stripe->createCheckoutSession([
            'mode' => 'subscription',
            'client_reference_id' => (string) $company->id,
            ...($subscription->gateway_customer_id !== null
                ? ['customer' => $subscription->gateway_customer_id]
                : ['customer_email' => $user->email]),
            'line_items' => [[
                'quantity' => 1,
                'price_data' => [
                    ...$this->priceData($plan, $interval),
                    'product_data' => ['name' => config('app.name').' · '.$plan->label()],
                ],
            ]],
            'metadata' => $metadata,
            'subscription_data' => ['metadata' => $metadata],
            'success_url' => BillingService::returnUrl($company, ['payment' => 'success']),
            'cancel_url' => BillingService::returnUrl($company, ['payment' => 'cancelled']),
        ]);

        return (string) ($session['url'] ?? throw BillingException::because('gateway_failed'));
    }

    /**
     * Change the price of the subscription's item; Stripe prorates the difference.
     */
    public function swap(Subscription $subscription, Plan $plan, BillingInterval $interval): void
    {
        $id = (string) $subscription->gateway_subscription_id;
        $item = $this->stripe->retrieveSubscription($id)['items']['data'][0] ?? throw BillingException::because('gateway_failed');

        $this->stripe->updateSubscription($id, [
            'items' => [[
                'id' => $item['id'],
                'price_data' => [...$this->priceData($plan, $interval), 'product' => $item['price']['product']],
            ]],
            'proration_behavior' => 'create_prorations',
            'metadata' => $this->metadata($subscription, $plan, $interval),
        ]);

        $subscription->forceFill(['plan' => $plan->key, 'interval' => $interval])->save();
    }

    public function setCancelAtPeriodEnd(Subscription $subscription, bool $cancel): void
    {
        $this->stripe->updateSubscription((string) $subscription->gateway_subscription_id, ['cancel_at_period_end' => $cancel]);
        $subscription->forceFill(['cancel_at_period_end' => $cancel])->save();
    }

    /**
     * Stripe's Customer Portal: payment methods, invoices, receipts.
     */
    public function portalUrl(Subscription $subscription): string
    {
        return $this->stripe->createPortalSession(
            (string) $subscription->gateway_customer_id,
            BillingService::returnUrl($subscription->company),
        );
    }

    public function handleWebhook(Request $request): Response
    {
        try {
            $event = Webhook::constructEvent(
                $request->getContent(),
                (string) $request->header('Stripe-Signature'),
                (string) config('services.stripe.webhook_secret'),
            )->toArray();
        } catch (SignatureVerificationException|UnexpectedValueException) {
            return response('Invalid signature.', 400);
        }

        /** @var array<string, mixed> $object */
        $object = $event['data']['object'] ?? [];

        match ($event['type'] ?? null) {
            'checkout.session.completed' => $this->checkoutCompleted($object),
            'invoice.paid' => $this->invoicePaid($object),
            'invoice.payment_failed' => $this->subscriptionFor($this->invoiceSubscriptionId($object))
                ?->forceFill(['status' => SubscriptionStatus::PastDue])->save(),
            'customer.subscription.updated' => $this->subscriptionUpdated($object),
            'customer.subscription.deleted' => $this->subscriptionDeleted($object),
            default => null,
        };

        return response('OK');
    }

    /**
     * @param  array<string, mixed>  $session
     */
    private function checkoutCompleted(array $session): void
    {
        $subscription = Subscription::query()->where('company_id', (int) ($session['client_reference_id'] ?? 0))->first();

        if ($subscription === null || ! is_string($session['subscription'] ?? null)) {
            return;
        }

        $plan = Plan::find((string) ($session['metadata']['plan'] ?? '')) ?? $subscription->currentPlan();
        $interval = BillingInterval::tryFrom((string) ($session['metadata']['interval'] ?? '')) ?? $subscription->interval;

        $subscription->forceFill([
            'gateway' => Company::GATEWAY_STRIPE,
            'gateway_customer_id' => $session['customer'] ?? $subscription->gateway_customer_id,
            'gateway_subscription_id' => $session['subscription'],
            'plan' => $plan->key,
            'interval' => $interval,
            'status' => SubscriptionStatus::Active,
            'cancel_at_period_end' => false,
            'cancelled_at' => null,
            // Until invoice.paid brings the real period.
            'current_period_start' => $subscription->current_period_start ?? now(),
            'current_period_end' => $subscription->isPaid() ? $subscription->current_period_end : $interval->after(now()),
        ])->save();
    }

    /**
     * A period was paid (the first or a renewal): copy the invoice and move
     * the subscription's period on.
     *
     * @param  array<string, mixed>  $invoice
     */
    private function invoicePaid(array $invoice): void
    {
        $subscription = $this->subscriptionFor($this->invoiceSubscriptionId($invoice));

        if ($subscription === null) {
            return;
        }

        $period = $invoice['lines']['data'][0]['period'] ?? [];
        $start = isset($period['start']) ? Carbon::createFromTimestamp($period['start']) : now();
        $end = isset($period['end']) ? Carbon::createFromTimestamp($period['end']) : $subscription->interval->after($start);
        $currency = strtoupper((string) ($invoice['currency'] ?? self::CURRENCY));
        $amount = Money::ofMinor((int) ($invoice['amount_paid'] ?? 0), $currency);

        DB::transaction(function () use ($subscription, $invoice, $start, $end, $currency, $amount): void {
            $record = BillingInvoice::query()->firstOrNew([
                'gateway' => Company::GATEWAY_STRIPE,
                'gateway_reference' => (string) $invoice['id'],
            ]);
            $record->forceFill([
                'company_id' => $subscription->company_id,
                'subscription_id' => $subscription->id,
                'plan' => $subscription->plan,
                'interval' => $subscription->interval,
                'currency' => $currency,
                'amount' => $amount,
                'status' => BillingInvoiceStatus::Paid,
                'period_start' => $start,
                'period_end' => $end,
                'paid_at' => now(),
            ])->save();

            $transaction = (string) ($invoice['payment_intent'] ?? $invoice['charge'] ?? $invoice['id']);
            $record->payments()->firstOrCreate(
                ['gateway' => Company::GATEWAY_STRIPE, 'gateway_transaction_id' => $transaction],
                [
                    'company_id' => $subscription->company_id,
                    'currency' => $currency,
                    'amount' => $amount,
                    'payload' => ['invoice' => $invoice['id'], 'number' => $invoice['number'] ?? null],
                    'paid_at' => now(),
                ],
            );

            $subscription->forceFill([
                'status' => SubscriptionStatus::Active,
                'current_period_start' => $start,
                'current_period_end' => $end,
            ])->save();
        });
    }

    /**
     * @param  array<string, mixed>  $remote
     */
    private function subscriptionUpdated(array $remote): void
    {
        $subscription = $this->subscriptionFor((string) ($remote['id'] ?? ''));

        if ($subscription === null) {
            return;
        }

        $periodEnd = $remote['current_period_end'] ?? $remote['items']['data'][0]['current_period_end'] ?? null;
        $plan = Plan::find((string) ($remote['metadata']['plan'] ?? ''));
        $interval = BillingInterval::tryFrom((string) ($remote['metadata']['interval'] ?? ''));

        $subscription->forceFill([
            'status' => match ($remote['status'] ?? null) {
                'active', 'trialing' => SubscriptionStatus::Active,
                'past_due', 'unpaid', 'incomplete' => SubscriptionStatus::PastDue,
                'canceled', 'incomplete_expired' => SubscriptionStatus::Cancelled,
                default => $subscription->status,
            },
            'cancel_at_period_end' => (bool) ($remote['cancel_at_period_end'] ?? false),
            'plan' => $plan->key ?? $subscription->plan,
            'interval' => $interval ?? $subscription->interval,
            'current_period_end' => is_int($periodEnd) ? Carbon::createFromTimestamp($periodEnd) : $subscription->current_period_end,
        ])->save();
    }

    /**
     * @param  array<string, mixed>  $remote
     */
    private function subscriptionDeleted(array $remote): void
    {
        $subscription = $this->subscriptionFor((string) ($remote['id'] ?? ''));

        $subscription?->forceFill([
            'status' => SubscriptionStatus::Cancelled,
            'cancelled_at' => now(),
            'cancel_at_period_end' => false,
            // Ended now, even if a period had been paid further.
            'current_period_end' => $subscription->current_period_end?->isFuture() === true ? now() : $subscription->current_period_end,
        ])->save();
    }

    private function subscriptionFor(?string $gatewaySubscriptionId): ?Subscription
    {
        return blank($gatewaySubscriptionId)
            ? null
            : Subscription::query()->where('gateway_subscription_id', $gatewaySubscriptionId)->first();
    }

    /**
     * Where an invoice names its subscription (older and newer API versions).
     *
     * @param  array<string, mixed>  $invoice
     */
    private function invoiceSubscriptionId(array $invoice): ?string
    {
        $id = $invoice['subscription'] ?? $invoice['parent']['subscription_details']['subscription'] ?? null;

        return is_string($id) ? $id : null;
    }

    /**
     * @return array{currency: string, unit_amount: int, recurring: array{interval: string}}
     */
    private function priceData(Plan $plan, BillingInterval $interval): array
    {
        $price = $plan->price(self::CURRENCY, $interval) ?? throw BillingException::because('no_price');

        return [
            'currency' => strtolower(self::CURRENCY),
            'unit_amount' => $price->getMinorAmount()->toInt(),
            'recurring' => ['interval' => $interval->value],
        ];
    }

    /**
     * @return array{company_id: string, plan: string, interval: string}
     */
    private function metadata(Subscription $subscription, Plan $plan, BillingInterval $interval): array
    {
        return ['company_id' => (string) $subscription->company_id, 'plan' => $plan->key, 'interval' => $interval->value];
    }
}

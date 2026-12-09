<?php

namespace App\Billing;

use App\Billing\Contracts\BillingGateway;
use App\Billing\Gateways\SslCommerzGateway;
use App\Billing\Gateways\StripeGateway;
use App\Billing\Models\BillingInvoice;
use App\Billing\Models\Subscription;
use App\Enums\BillingInterval;
use App\Enums\BillingInvoiceStatus;
use App\Enums\SubscriptionStatus;
use App\Filament\App\Pages\ManageBilling;
use App\Models\Company;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Billing operations that don't depend on the gateway: choosing a plan,
 * cancelling, and turning a paid invoice into a paid period.
 */
final class BillingService
{
    public function gateway(string $name): BillingGateway
    {
        return match ($name) {
            Company::GATEWAY_STRIPE => app(StripeGateway::class),
            Company::GATEWAY_SSLCOMMERZ => app(SslCommerzGateway::class),
            default => throw new InvalidArgumentException("Unknown billing gateway [{$name}]."),
        };
    }

    /**
     * Subscribe to (or switch to) a plan. Returns the gateway page to pay on,
     * or null when the change was made without one (a running subscription).
     *
     * @throws BillingException
     */
    public function choosePlan(Company $company, Plan $plan, BillingInterval $interval, User $user): ?string
    {
        $subscription = $this->syncGateway($company->billing(), $company);

        if ($plan->price($subscription->currency(), $interval) === null) {
            throw BillingException::because('no_price');
        }

        $gateway = $this->gateway($subscription->gateway);

        if ($subscription->changesInPlace()) {
            $gateway->swap($subscription, $plan, $interval);

            return null;
        }

        return $gateway->checkout($subscription, $plan, $interval, $user);
    }

    /**
     * Cancel at the end of the paid period, or resume a cancelled one before it ends.
     *
     * @throws BillingException
     */
    public function setCancelAtPeriodEnd(Company $company, bool $cancel): void
    {
        $subscription = $company->billing();

        if (! $subscription->isPaid() || $subscription->cancel_at_period_end === $cancel) {
            throw BillingException::because($cancel ? 'nothing_to_cancel' : 'nothing_to_resume');
        }

        $this->gateway($subscription->gateway)->setCancelAtPeriodEnd($subscription, $cancel);
    }

    /**
     * Record a payment of an invoice issued here (SSLCommerz) and extend the
     * subscription by one period of its plan: from the end of the period
     * still running, or from now. Safe to call twice for the same payment.
     *
     * @param  array<string, mixed>  $payload
     */
    public function markPaid(BillingInvoice $invoice, string $transactionId, array $payload = []): void
    {
        DB::transaction(function () use ($invoice, $transactionId, $payload): void {
            $invoice = BillingInvoice::query()->lockForUpdate()->findOrFail($invoice->id);

            if (! $invoice->isOpen()) {
                return;
            }

            $subscription = Subscription::query()->lockForUpdate()->findOrFail($invoice->subscription_id);
            $start = $subscription->isPaid() ? $subscription->current_period_end : now();
            $end = $invoice->interval->after($start);

            $invoice->forceFill([
                'status' => BillingInvoiceStatus::Paid,
                'paid_at' => now(),
                'period_start' => $start,
                'period_end' => $end,
            ])->save();

            $invoice->payments()->create([
                'company_id' => $invoice->company_id,
                'gateway' => $invoice->gateway,
                'currency' => $invoice->currency,
                'amount' => $invoice->amount,
                'gateway_transaction_id' => $transactionId,
                'payload' => $payload,
                'paid_at' => now(),
            ]);

            $subscription->forceFill([
                'plan' => $invoice->plan,
                'interval' => $invoice->interval,
                'status' => SubscriptionStatus::Active,
                'current_period_start' => $start,
                'current_period_end' => $end,
                'cancel_at_period_end' => false,
                'cancelled_at' => null,
                'next_plan' => null,
                'next_interval' => null,
            ])->save();
        });
    }

    /**
     * The company's billing page, where gateways send the user back.
     *
     * @param  array<string, string>  $query
     */
    public static function returnUrl(Company $company, array $query = []): string
    {
        $url = ManageBilling::getUrl(panel: 'app', tenant: $company);

        return $query === [] ? $url : $url.'?'.http_build_query($query);
    }

    /**
     * A subscription not yet paid follows the company's gateway (which the
     * platform admin may change); a running one stays where it is paid.
     */
    private function syncGateway(Subscription $subscription, Company $company): Subscription
    {
        if ($subscription->gateway !== $company->billing_gateway && ! $subscription->isPaid()) {
            $subscription->forceFill([
                'gateway' => $company->billing_gateway,
                'gateway_customer_id' => null,
                'gateway_subscription_id' => null,
            ])->save();
        }

        return $subscription;
    }
}

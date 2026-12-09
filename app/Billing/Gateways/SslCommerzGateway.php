<?php

namespace App\Billing\Gateways;

use App\Billing\BillingException;
use App\Billing\BillingService;
use App\Billing\Contracts\BillingGateway;
use App\Billing\Models\BillingInvoice;
use App\Billing\Models\Subscription;
use App\Billing\Plan;
use App\Enums\BillingInterval;
use App\Enums\BillingInvoiceStatus;
use App\Models\Company;
use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * SSLCommerz has no recurring billing, so each period is an invoice issued
 * here (the first when a plan is chosen, then a renewal invoice before the
 * period ends) and paid on SSLCommerz's hosted page. A payment only counts
 * once SSLCommerz's validation API confirms it, for the invoice's exact
 * amount and currency: the IPN and the browser's return are only hints.
 */
final class SslCommerzGateway implements BillingGateway
{
    public function __construct(private readonly BillingService $billing) {}

    public function checkout(Subscription $subscription, Plan $plan, BillingInterval $interval, User $user): string
    {
        // One invoice to pay at a time: a new choice replaces any unpaid one.
        $subscription->voidOpenInvoices();

        return $this->pay(self::issueInvoice($subscription, $plan, $interval), $user);
    }

    /**
     * An open invoice for one period of a plan.
     */
    public static function issueInvoice(Subscription $subscription, Plan $plan, BillingInterval $interval, ?string $dueOn = null): BillingInvoice
    {
        $price = $plan->price($subscription->currency(), $interval) ?? throw BillingException::because('no_price');

        return $subscription->invoices()->create([
            'company_id' => $subscription->company_id,
            'plan' => $plan->key,
            'interval' => $interval,
            'currency' => $subscription->currency(),
            'amount' => $price,
            'status' => BillingInvoiceStatus::Open,
            'due_on' => $dueOn ?? now()->toDateString(),
            'gateway' => Company::GATEWAY_SSLCOMMERZ,
        ]);
    }

    /**
     * Open a payment session for an invoice: the hosted page's URL.
     *
     * @throws BillingException when SSLCommerz refuses or can't be reached
     */
    public function pay(BillingInvoice $invoice, User $user): string
    {
        $company = $invoice->company;
        // A new transaction id per attempt; the latest is the one that can pay the invoice.
        $transactionId = $invoice->number.'-'.Str::upper(Str::random(8));
        $invoice->forceFill(['gateway_reference' => $transactionId])->save();
        $ipn = route('billing.webhook', ['gateway' => Company::GATEWAY_SSLCOMMERZ]);

        try {
            $response = Http::asForm()->timeout(30)->post($this->baseUrl().'/gwprocess/v4/api.php', [
                ...$this->credentials(),
                'total_amount' => (string) $invoice->amount->getAmount(),
                'currency' => $invoice->currency,
                'tran_id' => $transactionId,
                'success_url' => route('billing.sslcommerz.return', ['result' => 'success']),
                'fail_url' => route('billing.sslcommerz.return', ['result' => 'fail']),
                'cancel_url' => route('billing.sslcommerz.return', ['result' => 'cancel']),
                'ipn_url' => $ipn,
                'cus_name' => $user->name,
                'cus_email' => $user->email,
                'cus_phone' => $company->phone ?? 'N/A',
                'cus_add1' => $company->address ?? 'N/A',
                'cus_city' => 'N/A',
                'cus_country' => 'Bangladesh',
                'shipping_method' => 'NO',
                'product_name' => config('app.name').' '.$invoice->planLabel(),
                'product_category' => 'Software subscription',
                'product_profile' => 'non-physical-goods',
                'value_a' => (string) $invoice->id,
            ]);
        } catch (ConnectionException) {
            throw BillingException::because('gateway_failed');
        }

        $url = $response->json('GatewayPageURL');

        if (! $response->successful() || $response->json('status') !== 'SUCCESS' || ! is_string($url) || $url === '') {
            throw BillingException::because('gateway_failed');
        }

        return $url;
    }

    /**
     * Takes effect at the next renewal: the renewal invoice is for the new plan.
     */
    public function swap(Subscription $subscription, Plan $plan, BillingInterval $interval): void
    {
        $subscription->forceFill(['next_plan' => $plan->key, 'next_interval' => $interval])->save();

        // An unpaid renewal invoice for the old plan is replaced at the next run.
        $subscription->voidOpenInvoices();
    }

    public function setCancelAtPeriodEnd(Subscription $subscription, bool $cancel): void
    {
        $subscription->forceFill(['cancel_at_period_end' => $cancel])->save();

        if ($cancel) {
            $subscription->voidOpenInvoices();
        }
    }

    /**
     * The IPN: SSLCommerz tells us a transaction finished.
     */
    public function handleWebhook(Request $request): Response
    {
        $invoice = $this->confirm($request->string('val_id')->toString(), $request->string('tran_id')->toString());

        return $invoice !== null && ! $invoice->isOpen() ? response('OK') : response('Not validated.', 400);
    }

    /**
     * Check a transaction with SSLCommerz's validation API and, if it pays its
     * invoice in full, mark the invoice paid. Returns the invoice the
     * transaction was for (paid or not), or null if there is none.
     */
    public function confirm(string $validationId, string $transactionId): ?BillingInvoice
    {
        if ($validationId === '' || $transactionId === '') {
            return null;
        }

        $invoice = BillingInvoice::forTransaction(Company::GATEWAY_SSLCOMMERZ, $transactionId);

        if ($invoice === null || ! $invoice->isOpen()) {
            return $invoice;
        }

        try {
            $validation = Http::timeout(30)->get($this->baseUrl().'/validator/api/validationserverAPI.php', [
                'val_id' => $validationId,
                ...$this->credentials(),
                'format' => 'json',
                'v' => 1,
            ])->json();
        } catch (ConnectionException) {
            return $invoice;
        }

        if (is_array($validation) && $this->pays($validation, $invoice)) {
            $this->billing->markPaid(
                $invoice,
                (string) ($validation['bank_tran_id'] ?? $validationId),
                array_intersect_key($validation, array_flip(['status', 'tran_id', 'val_id', 'amount', 'currency', 'card_type', 'bank_tran_id', 'tran_date'])),
            );
        }

        return $invoice->refresh();
    }

    /**
     * A valid transaction for this invoice, for its amount in its currency.
     *
     * @param  array<string, mixed>  $validation
     */
    private function pays(array $validation, BillingInvoice $invoice): bool
    {
        $amount = $validation['currency_amount'] ?? $validation['amount'] ?? null;
        $currency = $validation['currency_type'] ?? $validation['currency'] ?? null;

        return in_array($validation['status'] ?? null, ['VALID', 'VALIDATED'], true)
            && ($validation['tran_id'] ?? null) === $invoice->gateway_reference
            && $currency === $invoice->currency
            && is_numeric($amount)
            && BigDecimal::of((string) $amount)->isEqualTo($invoice->amount->getAmount());
    }

    /**
     * @return array{store_id: mixed, store_passwd: mixed}
     */
    private function credentials(): array
    {
        return [
            'store_id' => config('services.sslcommerz.store_id'),
            'store_passwd' => config('services.sslcommerz.store_password'),
        ];
    }

    private function baseUrl(): string
    {
        return config('services.sslcommerz.sandbox')
            ? 'https://sandbox.sslcommerz.com'
            : 'https://securepay.sslcommerz.com';
    }
}

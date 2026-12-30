<?php

use App\Billing\BillingService;
use App\Billing\Gateways\SslCommerzGateway;
use App\Billing\Models\BillingInvoice;
use App\Billing\Models\BillingPayment;
use App\Billing\Plan;
use App\Billing\Stripe\StripeApi;
use App\Enums\BillingInterval;
use App\Enums\BillingInvoiceStatus;
use App\Enums\CompanyRole;
use App\Enums\SubscriptionStatus;
use App\Models\Company;
use App\Notifications\BillingInvoiceIssuedNotification;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;

/**
 * Stands in for Stripe: records calls, answers like Stripe would.
 */
class FakeStripeApi implements StripeApi
{
    /** @var list<array{0: string, 1: mixed}> */
    public array $calls = [];

    public function createCheckoutSession(array $params): array
    {
        $this->calls[] = ['checkout', $params];

        return ['id' => 'cs_test_1', 'url' => 'https://checkout.stripe.test/cs_test_1'];
    }

    public function createPortalSession(string $customerId, string $returnUrl): string
    {
        $this->calls[] = ['portal', $customerId];

        return 'https://billing.stripe.test/p/'.$customerId;
    }

    public function retrieveSubscription(string $subscriptionId): array
    {
        return ['id' => $subscriptionId, 'items' => ['data' => [['id' => 'si_1', 'price' => ['product' => 'prod_1']]]]];
    }

    public function updateSubscription(string $subscriptionId, array $params): array
    {
        $this->calls[] = ['update', $params];

        return ['id' => $subscriptionId];
    }
}

/**
 * Send a Stripe webhook, signed like Stripe signs them.
 *
 * @param  array<string, mixed>  $object
 */
function stripeEvent(string $type, array $object, ?string $secret = null): TestResponse
{
    $payload = json_encode(['id' => 'evt_'.uniqid(), 'object' => 'event', 'type' => $type, 'data' => ['object' => $object]]);
    $timestamp = time();
    $signature = hash_hmac('sha256', $timestamp.'.'.$payload, $secret ?? 'whsec_test');

    return test()->call('POST', '/billing/stripe/webhook', [], [], [], [
        'HTTP_STRIPE_SIGNATURE' => "t={$timestamp},v1={$signature}",
        'CONTENT_TYPE' => 'application/json',
    ], $payload);
}

/**
 * Fake SSLCommerz: sessions open, and validation answers with $validation.
 *
 * @param  array<string, mixed>  $validation
 */
function fakeSslCommerz(array $validation = []): void
{
    Http::fake([
        'sandbox.sslcommerz.com/gwprocess/*' => Http::response(['status' => 'SUCCESS', 'GatewayPageURL' => 'https://sandbox.sslcommerz.com/pay/abc']),
        'sandbox.sslcommerz.com/validator/*' => function (HttpRequest $request) use ($validation) {
            $invoice = BillingInvoice::query()->latest('id')->firstOrFail();

            return Http::response([
                'status' => 'VALID',
                'tran_id' => $invoice->gateway_reference,
                'val_id' => $request['val_id'],
                'amount' => (string) $invoice->amount->getAmount(),
                'currency' => 'BDT',
                'bank_tran_id' => 'BANK-'.$request['val_id'],
                ...$validation,
            ]);
        },
    ]);
}

beforeEach(function () {
    config([
        'services.stripe.webhook_secret' => 'whsec_test',
        'services.sslcommerz.store_id' => 'teststore',
        'services.sslcommerz.store_password' => 'secret',
        'services.sslcommerz.sandbox' => true,
    ]);
    $this->stripe = new FakeStripeApi;
    app()->instance(StripeApi::class, $this->stripe);
});

describe('Stripe', function () {
    beforeEach(function () {
        [$this->company, $this->owner] = companyWithMember(CompanyRole::Owner);
    });

    it('sends the user to Checkout for the plan, priced from the config', function () {
        $url = app(BillingService::class)->choosePlan($this->company, Plan::get('growth'), BillingInterval::Month, $this->owner);

        expect($url)->toBe('https://checkout.stripe.test/cs_test_1');

        [$call, $params] = $this->stripe->calls[0];
        expect($call)->toBe('checkout')
            ->and($params['mode'])->toBe('subscription')
            ->and($params['client_reference_id'])->toBe((string) $this->company->id)
            ->and($params['customer_email'])->toBe($this->owner->email)
            ->and($params['line_items'][0]['price_data'])->toMatchArray([
                'currency' => 'usd',
                'unit_amount' => 4900,
                'recurring' => ['interval' => 'month'],
            ])
            ->and($params['subscription_data']['metadata'])->toBe(['company_id' => (string) $this->company->id, 'plan' => 'growth', 'interval' => 'month'])
            ->and($params['success_url'])->toContain('/billing?payment=success');
    });

    it('follows Stripe’s webhooks through payment, renewal, failure and cancellation', function () {
        stripeEvent('checkout.session.completed', [
            'client_reference_id' => (string) $this->company->id,
            'customer' => 'cus_1',
            'subscription' => 'sub_1',
            'metadata' => ['plan' => 'growth', 'interval' => 'year'],
        ])->assertOk();

        $subscription = $this->company->billing()->fresh();
        expect($subscription->status)->toBe(SubscriptionStatus::Active)
            ->and($subscription->plan)->toBe('growth')
            ->and($subscription->interval)->toBe(BillingInterval::Year)
            ->and($subscription->gateway_customer_id)->toBe('cus_1')
            ->and($subscription->isPaid())->toBeTrue()
            ->and($subscription->onTrial())->toBeFalse();

        $start = now()->startOfDay();
        $invoice = [
            'id' => 'in_1',
            'number' => 'ABC-0001',
            'subscription' => 'sub_1',
            'currency' => 'usd',
            'amount_paid' => 49000,
            'payment_intent' => 'pi_1',
            'lines' => ['data' => [['period' => ['start' => $start->timestamp, 'end' => $start->copy()->addYear()->timestamp]]]],
        ];
        stripeEvent('invoice.paid', $invoice)->assertOk();
        // Stripe may send an event more than once.
        stripeEvent('invoice.paid', $invoice)->assertOk();

        $record = BillingInvoice::query()->sole();
        expect($record->status)->toBe(BillingInvoiceStatus::Paid)
            ->and((string) $record->amount->getAmount())->toBe('490.00')
            ->and($record->currency)->toBe('USD')
            ->and($record->number)->toStartWith('BI-')
            ->and($record->period_end->toDateString())->toBe($start->copy()->addYear()->toDateString())
            ->and(BillingPayment::query()->sole()->gateway_transaction_id)->toBe('pi_1')
            ->and($subscription->fresh()->current_period_end->toDateString())->toBe($start->copy()->addYear()->toDateString());

        stripeEvent('invoice.payment_failed', ['id' => 'in_2', 'subscription' => 'sub_1'])->assertOk();
        expect($subscription->fresh()->status)->toBe(SubscriptionStatus::PastDue);

        stripeEvent('customer.subscription.deleted', ['id' => 'sub_1', 'status' => 'canceled'])->assertOk();
        expect($subscription->fresh()->status)->toBe(SubscriptionStatus::Cancelled)
            ->and($subscription->fresh()->isLocked())->toBeTrue();
    });

    it('refuses webhooks without Stripe’s signature', function () {
        stripeEvent('checkout.session.completed', ['client_reference_id' => (string) $this->company->id, 'subscription' => 'sub_x'], 'whsec_wrong')
            ->assertStatus(400);

        expect($this->company->billing()->fresh()->gateway_subscription_id)->toBeNull();
    });

    it('changes, cancels and resumes a running subscription at Stripe', function () {
        onPlan($this->company, 'growth', attributes: ['gateway_customer_id' => 'cus_1', 'gateway_subscription_id' => 'sub_1']);

        expect(app(BillingService::class)->choosePlan($this->company, Plan::get('business'), BillingInterval::Year, $this->owner))->toBeNull();

        [, $params] = $this->stripe->calls[0];
        expect($params['items'][0])->toMatchArray(['id' => 'si_1'])
            ->and($params['items'][0]['price_data'])->toMatchArray(['product' => 'prod_1', 'unit_amount' => 99000, 'recurring' => ['interval' => 'year']])
            ->and($params['proration_behavior'])->toBe('create_prorations')
            ->and($this->company->billing()->fresh()->plan)->toBe('business');

        app(BillingService::class)->setCancelAtPeriodEnd($this->company, true);
        expect($this->stripe->calls[1])->toBe(['update', ['cancel_at_period_end' => true]])
            ->and($this->company->billing()->cancel_at_period_end)->toBeTrue();

        app(BillingService::class)->setCancelAtPeriodEnd($this->company, false);
        expect($this->stripe->calls[2])->toBe(['update', ['cancel_at_period_end' => false]]);
    });
});

describe('SSLCommerz', function () {
    beforeEach(function () {
        [$this->company, $this->owner] = companyWithMember(CompanyRole::Owner, ['country' => 'BD', 'base_currency' => 'BDT']);
    });

    it('issues an invoice and opens a payment session for it', function () {
        fakeSslCommerz();

        $url = app(BillingService::class)->choosePlan($this->company, Plan::get('starter'), BillingInterval::Month, $this->owner);

        $invoice = BillingInvoice::query()->sole();
        expect($url)->toBe('https://sandbox.sslcommerz.com/pay/abc')
            ->and($invoice->status)->toBe(BillingInvoiceStatus::Open)
            ->and((string) $invoice->amount->getAmount())->toBe('1500.00')
            ->and($invoice->currency)->toBe('BDT');

        Http::assertSent(fn (HttpRequest $request): bool => str_contains($request->url(), '/gwprocess/v4/api.php')
            && $request['total_amount'] === '1500.00'
            && $request['currency'] === 'BDT'
            && $request['tran_id'] === $invoice->gateway_reference
            && $request['store_id'] === 'teststore'
            && str_ends_with($request['ipn_url'], '/billing/sslcommerz/webhook'));
    });

    it('counts a payment once SSLCommerz validates it, once', function () {
        fakeSslCommerz();
        app(BillingService::class)->choosePlan($this->company, Plan::get('starter'), BillingInterval::Month, $this->owner);
        $invoice = BillingInvoice::query()->sole();

        $this->post('/billing/sslcommerz/webhook', ['tran_id' => $invoice->gateway_reference, 'val_id' => 'VAL1', 'status' => 'VALID'])->assertOk();
        $this->post('/billing/sslcommerz/webhook', ['tran_id' => $invoice->gateway_reference, 'val_id' => 'VAL1', 'status' => 'VALID'])->assertOk();

        $subscription = $this->company->billing()->fresh();
        expect($invoice->fresh()->status)->toBe(BillingInvoiceStatus::Paid)
            ->and(BillingPayment::query()->sole()->gateway_transaction_id)->toBe('BANK-VAL1')
            ->and($subscription->status)->toBe(SubscriptionStatus::Active)
            ->and($subscription->plan)->toBe('starter')
            ->and($subscription->current_period_end->toDateString())->toBe(now()->addMonthNoOverflow()->toDateString());

        // The browser comes back too: on to the billing page.
        $this->post('/billing/sslcommerz/return/success', ['tran_id' => $invoice->gateway_reference, 'val_id' => 'VAL1'])
            ->assertRedirect(BillingService::returnUrl($this->company, ['payment' => 'success']));
    });

    it('ignores payments that don’t match the invoice', function (array $validation) {
        fakeSslCommerz($validation);
        app(BillingService::class)->choosePlan($this->company, Plan::get('starter'), BillingInterval::Month, $this->owner);
        $invoice = BillingInvoice::query()->sole();

        $this->post('/billing/sslcommerz/webhook', ['tran_id' => $invoice->gateway_reference, 'val_id' => 'VAL1'])->assertStatus(400);

        expect($invoice->fresh()->isOpen())->toBeTrue()
            ->and($this->company->billing()->fresh()->onTrial())->toBeTrue();

        $this->post('/billing/sslcommerz/return/fail', ['tran_id' => $invoice->gateway_reference])
            ->assertRedirect(BillingService::returnUrl($this->company, ['payment' => 'failed']));
    })->with([
        'too little' => [['amount' => '15.00']],
        'other currency' => [['currency' => 'USD']],
        'not valid' => [['status' => 'FAILED']],
        'other transaction' => [['tran_id' => 'SOMETHING-ELSE']],
    ]);

    it('issues renewal invoices before the period ends and tells the billing managers', function () {
        Notification::fake();
        fakeSslCommerz();
        $staff = memberWith($this->company, CompanyRole::Staff);
        $subscription = onPlan($this->company, 'starter', '+3 days', attributes: ['next_plan' => 'growth', 'next_interval' => BillingInterval::Year]);

        $this->artisan('billing:renewals')->assertSuccessful();
        $this->artisan('billing:renewals')->assertSuccessful();

        $invoice = BillingInvoice::query()->sole();
        expect($invoice->plan)->toBe('growth')
            ->and($invoice->interval)->toBe(BillingInterval::Year)
            ->and((string) $invoice->amount->getAmount())->toBe('40000.00')
            ->and($invoice->due_on->toDateString())->toBe(now()->addDays(3)->toDateString());
        Notification::assertSentTo($this->owner, BillingInvoiceIssuedNotification::class);
        Notification::assertNotSentTo($staff, BillingInvoiceIssuedNotification::class);

        // Paid early: the new year starts when the current month ends.
        app(SslCommerzGateway::class)->pay($invoice, $this->owner);
        $this->post('/billing/sslcommerz/webhook', ['tran_id' => $invoice->fresh()->gateway_reference, 'val_id' => 'VAL2'])->assertOk();

        $subscription->refresh();
        expect($subscription->plan)->toBe('growth')
            ->and($subscription->next_plan)->toBeNull()
            ->and($subscription->current_period_end->toDateString())->toBe(now()->addDays(3)->addYearNoOverflow()->toDateString());
    });

    it('ends a subscription cancelled at period end instead of renewing it', function () {
        $subscription = onPlan($this->company, 'starter', '+1 day');
        app(BillingService::class)->setCancelAtPeriodEnd($this->company, true);

        $this->artisan('billing:renewals')->assertSuccessful();
        expect(BillingInvoice::query()->count())->toBe(0)
            ->and($subscription->fresh()->status)->toBe(SubscriptionStatus::Active);

        $this->travel(2)->days();
        $this->artisan('billing:renewals')->assertSuccessful();
        expect($subscription->fresh()->status)->toBe(SubscriptionStatus::Cancelled)
            ->and($subscription->fresh()->isLocked())->toBeTrue();
    });

    it('changes plan at the next renewal while a period is paid', function () {
        $subscription = onPlan($this->company, 'starter', '+20 days');

        expect(app(BillingService::class)->choosePlan($this->company, Plan::get('business'), BillingInterval::Month, $this->owner))->toBeNull()
            ->and($subscription->fresh()->plan)->toBe('starter')
            ->and($subscription->fresh()->next_plan)->toBe('business');
    });
});

it('only accepts known gateways', function () {
    $this->post('/billing/paypal/webhook')->assertNotFound();
    expect(Company::GATEWAY_STRIPE)->toBe('stripe');
});

it('limits how often one address may call the payment routes', function () {
    foreach (range(1, 120) as $i) {
        stripeEvent('invoice.paid', [], 'whsec_wrong')->assertStatus(400);
    }

    stripeEvent('invoice.paid', [], 'whsec_wrong')->assertTooManyRequests();

    // Counted apart from the page customers come back to, and from other addresses.
    $this->get('/billing/sslcommerz/return/cancel')->assertRedirect('/');
    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9']);
    $this->post('/billing/stripe/webhook')->assertStatus(400);
});

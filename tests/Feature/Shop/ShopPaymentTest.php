<?php

use App\Actions\Sales\CancelSalesOrder;
use App\Actions\Sales\FulfilSalesOrder;
use App\Actions\Sales\RecordSalesPayment;
use App\Actions\Sales\SalesException;
use App\Enums\PaymentKind;
use App\Enums\PaymentMethod;
use App\Enums\SalesOrderStatus;
use App\Enums\ShopPaymentStatus;
use App\Filament\App\Resources\SalesOrders\Pages\ViewSalesOrder;
use App\Models\SalesOrder;
use App\Models\SalesPayment;
use App\Models\ShopPayment;
use App\Models\Storefront;
use App\Notifications\ShopOrderNotification;
use App\Services\Shop\ShopPayments;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;

beforeEach(function () {
    Storage::fake('public');
    Notification::fake();
    $company = shopWithOrders();
    $this->owner = $company->users()->firstOrFail();
    $this->order = placedShopOrder(['payment_method' => 'sslcommerz']);
    $this->gateway = (object) ['down' => false, 'validation' => [], 'paid' => []];

    // SSLCommerz: "VAL-<transaction>" validates that transaction's payment in full.
    Http::fake(function (HttpRequest $request) {
        if ($this->gateway->down) {
            throw new ConnectionException('down');
        }

        if (str_contains($request->url(), '/gwprocess/')) {
            return Http::response(['status' => 'SUCCESS', 'GatewayPageURL' => 'https://sandbox.sslcommerz.com/pay/abc']);
        }

        if (str_contains($request->url(), 'merchantTransIDvalidationAPI')) {
            return Http::response(['APIConnect' => 'DONE', 'element' => in_array($request['tran_id'], $this->gateway->paid, true)
                ? [['val_id' => 'VAL-'.$request['tran_id'], 'status' => 'VALID'], ['val_id' => '', 'status' => 'FAILED']]
                : []]);
        }

        return Http::response([
            'status' => 'VALID', 'tran_id' => str_replace('VAL-', '', $request['val_id']), 'val_id' => $request['val_id'],
            'amount' => '300.00', 'currency' => 'BDT', 'currency_type' => 'BDT', 'currency_amount' => '300.00',
            'bank_tran_id' => 'BANK1', 'card_type' => 'BKASH-BKash', 'risk_level' => '0',
            ...$this->gateway->validation,
        ]);
    });
});

function startPayment(?SalesOrder $order = null, string $returnUrl = 'https://shop.example/checkout/return'): TestResponse
{
    return api(test()->token)->postJson('/api/v1/shop/orders/'.($order ?? test()->order)->id.'/payment', ['return_url' => $returnUrl]);
}

function openPayment(): ShopPayment
{
    startPayment()->assertOk();

    return ShopPayment::query()->latest('id')->firstOrFail();
}

/**
 * What SSLCommerz's server posts, from outside any company.
 */
function ipn(ShopPayment $payment, array $changes = []): TestResponse
{
    useCompany(null);
    $answer = test()->post('/shop/payments/ipn', ['tran_id' => $payment->transaction_id, 'val_id' => 'VAL-'.$payment->transaction_id, 'status' => 'VALID', ...$changes]);
    useCompany(test()->company);

    return $answer;
}

function shopOrder(?SalesOrder $order = null): array
{
    return api(test()->token)->getJson('/api/v1/shop/orders/'.($order ?? test()->order)->id)->assertOk()->json('data');
}

it('waits for the payment, and tells staff once it arrives', function () {
    Notification::assertNothingSent();
    expect(shopOrder()['status'])->toBe('awaiting_payment');
    expect(fn () => app(FulfilSalesOrder::class)($this->order, $this->owner))->toThrow(SalesException::class);

    startPayment()->assertOk()->assertExactJson(['data' => [
        'redirect_url' => 'https://sandbox.sslcommerz.com/pay/abc',
        'expires_at' => $this->order->delivery->payment_expires_at->toIso8601String(),
    ]]);

    $payment = ShopPayment::query()->sole();
    Http::assertSent(fn (HttpRequest $request): bool => str_contains($request->url(), 'sandbox.sslcommerz.com/gwprocess/v4/api.php')
        && $request['store_id'] === 'the-store'
        && $request['store_passwd'] === 'top-secret'
        && $request['total_amount'] === '300.00'
        && $request['tran_id'] === $payment->transaction_id
        && strlen($request['tran_id']) <= 30
        && $request['cus_email'] === 'shop@example.com'
        && str_ends_with($request['ipn_url'], '/shop/payments/ipn'));

    ipn($payment)->assertOk();
    // Again, and from the browser.
    ipn($payment)->assertOk();
    $this->post('/shop/payments/return/success', ['tran_id' => $payment->transaction_id, 'val_id' => 'VAL-'.$payment->transaction_id])
        ->assertRedirect("https://shop.example/checkout/return?order={$this->order->id}&result=success");

    useCompany($this->company);
    $record = SalesPayment::query()->sole();
    expect($record->method)->toBe(PaymentMethod::Mobile)
        ->and($record->reference)->toBe('BANK1')
        ->and($record->created_by)->toBeNull()
        ->and($payment->refresh()->status)->toBe(ShopPaymentStatus::Paid)
        ->and(shopOrder())->toMatchArray(['status' => 'processing', 'payment' => ['method' => 'sslcommerz', 'status' => 'paid', 'expires_at' => null]])
        ->and(array_column(shopOrder()['timeline'], 'event'))->toBe(['placed', 'paid']);
    Notification::assertSentTimes(ShopOrderNotification::class, 1);

    startPayment()->assertUnprocessable()->assertExactJson(shopFixture('../errors/already_paid')['body']);
    expect(DB::table('activity_log')->get()->toJson())->not->toContain('top-secret');
});

it('ignores notices that aren\'t a payment of this order', function (array $validation) {
    $payment = openPayment();
    $this->gateway->validation = $validation;

    ipn($payment)->assertStatus(400);
    $this->post('/shop/payments/return/success', ['tran_id' => $payment->transaction_id, 'val_id' => 'VAL-1'])
        ->assertRedirectContains('result=failed');

    useCompany($this->company);
    expect($payment->refresh()->status)->toBe(ShopPaymentStatus::Pending)->and(shopOrder()['payment']['status'])->toBe('pending');
})->with([
    'too little' => [['amount' => '3.00', 'currency_amount' => '3.00']],
    'other currency' => [['currency_type' => 'USD']],
    'not valid' => [['status' => 'INVALID_TRANSACTION']],
    'another transaction' => [['tran_id' => 'SOMETHING-ELSE']],
]);

it('believes neither a made-up notice nor a made-up return', function () {
    $payment = openPayment();

    $this->post('/shop/payments/ipn')->assertStatus(400);
    $this->post('/shop/payments/ipn', ['tran_id' => ['x'], 'val_id' => ['x']])->assertStatus(400);
    $this->post('/shop/payments/ipn', ['tran_id' => 'nope', 'val_id' => 'x'])->assertStatus(400);
    $this->get('/shop/payments/return/success?tran_id=nope')->assertRedirect('/');
    // Without a validation id there is nothing to ask about.
    $this->get('/shop/payments/return/success?tran_id='.$payment->transaction_id)->assertRedirectContains('result=failed');
    $this->get('/shop/payments/return/cancel?tran_id='.$payment->transaction_id)->assertRedirectContains('result=cancelled');
    $this->get('/shop/payments/return/fail?tran_id='.$payment->transaction_id)->assertRedirectContains('result=failed');

    useCompany($this->company);
    expect($payment->refresh()->status)->toBe(ShopPaymentStatus::Pending);
});

it('returns only to the shop', function (string $url) {
    expect(startPayment(returnUrl: $url)->assertUnprocessable()->json('error.fields'))->toHaveKey('return_url');
    Http::assertNothingSent();
})->with([
    'https://evil.example/x', 'https://shop.example.evil.example/x', 'https://shop.example@evil.example/x',
    'http://shop.example/x', 'https://shop.example/x?order=1', 'https://shop.example/x#y', "https://shop.example/x\ny", 'https://shop.example\\@evil.example',
]);

it('refuses to open a payment that can\'t be made', function () {
    expect(startPayment(placedShopOrder())->assertUnprocessable()->json('error.code'))->toBe('payment_unavailable');

    $this->gateway->down = true;
    startPayment()->assertUnprocessable()->assertExactJson(shopFixture('../errors/payment_unavailable')['body']);
    expect(ShopPayment::query()->sole()->status)->toBe(ShopPaymentStatus::Failed);
    $this->gateway->down = false;

    Storefront::current()->update(['sslcommerz_enabled' => false]);
    expect(startPayment()->json('error.code'))->toBe('payment_unavailable');
    Storefront::current()->update(['sslcommerz_enabled' => true]);

    $this->travel(46)->minutes();
    startPayment()->assertUnprocessable()->assertExactJson(shopFixture('../errors/order_expired')['body']);
});

it('doesn\'t offer online payment outside what SSLCommerz takes', function () {
    $this->zone->update(['charge' => '0']);
    $this->tea->update(['price' => '4']);

    placeShopOrder(['payment_method' => 'sslcommerz', 'expected_total' => '8'])->assertUnprocessable()->assertJsonPath('error.code', 'payment_unavailable');
    placeShopOrder(['expected_total' => '8'])->assertCreated();
});

it('finds a payment whose notice was lost', function () {
    $payment = openPayment();
    $check = fn () => api($this->token)->postJson("/api/v1/shop/orders/{$this->order->id}/payment/check")->assertOk()->json('data.payment.status');

    expect($check())->toBe('pending');
    $this->gateway->down = true;
    expect($check())->toBe('pending');
    $this->gateway->down = false;
    $this->gateway->paid = [$payment->transaction_id];
    expect($check())->toBe('paid');
});

it('notices an earlier payment instead of taking a second one', function () {
    $this->gateway->paid = [openPayment()->transaction_id];

    startPayment()->assertUnprocessable()->assertJsonPath('error.code', 'already_paid');
    expect(ShopPayment::query()->count())->toBe(1);
});

it('gives the stock back when nobody pays in time', function () {
    openPayment();
    $expire = function (): void {
        useCompany(null);
        $this->artisan('shop:expire-orders')->assertSuccessful();
        useCompany($this->company);
    };

    $this->travel(44)->minutes();
    $expire();
    expect(shopOrder()['status'])->toBe('awaiting_payment')->and(teaLeft())->toBe('8.000');

    // Kept a little longer while SSLCommerz can't say whether it was paid.
    $this->travel(2)->minutes();
    $this->gateway->down = true;
    $expire();
    expect(shopOrder()['status'])->toBe('awaiting_payment');

    $this->gateway->down = false;
    $expire();
    expect(shopOrder())->toMatchArray(['status' => 'cancelled', 'payment' => ['method' => 'sslcommerz', 'status' => 'unpaid', 'expires_at' => null]])
        ->and(teaLeft())->toBe('10.000');
});

it('cancels in the end when SSLCommerz stays silent', function () {
    openPayment();
    $this->gateway->down = true;
    $this->travel(76)->minutes();

    $this->artisan('shop:expire-orders')->assertSuccessful();

    useCompany($this->company);
    expect($this->order->refresh()->status)->toBe(SalesOrderStatus::Cancelled);
});

it('keeps an order that turns out to be paid', function () {
    $this->gateway->paid = [openPayment()->transaction_id];
    $this->travel(46)->minutes();

    $this->artisan('shop:expire-orders')->assertSuccessful();

    useCompany($this->company);
    expect(shopOrder()['status'])->toBe('processing')->and(shopOrder()['payment']['status'])->toBe('paid');
});

it('asks for a refund when the money comes too late', function () {
    $payment = openPayment();
    app(CancelSalesOrder::class)($this->order, $this->owner);

    // Found without a notice, by the hourly look.
    $this->gateway->paid = [$payment->transaction_id];
    $this->travel(61)->minutes();
    useCompany(null);
    $this->artisan('shop:expire-orders')->assertSuccessful();
    useCompany($this->company);

    expect($payment->refresh()->status)->toBe(ShopPaymentStatus::RefundDue)
        ->and(shopOrder())->toMatchArray(['status' => 'cancelled', 'payment' => ['method' => 'sslcommerz', 'status' => 'refund_due', 'expires_at' => null]])
        ->and(SalesPayment::query()->count())->toBe(0);
    Notification::assertSentTo($this->owner, ShopOrderNotification::class, fn (ShopOrderNotification $notice): bool => $notice->message === ShopOrderNotification::REFUND_DUE);
    $this->get('/shop/payments/return/success?val_id=x&tran_id='.$payment->transaction_id)->assertRedirectContains('result=failed');

    useCompany($this->company);
    app(ShopPayments::class)->markRefunded($payment);
    expect(shopOrder()['payment']['status'])->toBe('refunded');
});

it('asks for a refund when an order is paid twice', function () {
    $first = openPayment();
    $second = openPayment();

    ipn($first)->assertOk();
    ipn($second)->assertOk();

    expect($first->refresh()->status)->toBe(ShopPaymentStatus::Paid)
        ->and($second->refresh()->status)->toBe(ShopPaymentStatus::RefundDue)
        ->and(SalesPayment::query()->count())->toBe(1)
        ->and(shopOrder()['status'])->toBe('processing');
});

it('warns about a payment SSLCommerz finds risky', function () {
    $this->gateway->validation = ['risk_level' => '1'];
    $payment = openPayment();
    ipn($payment)->assertOk();

    expect($payment->refresh()->is_risky)->toBeTrue()->and(shopOrder()['payment']['status'])->toBe('paid');
    Notification::assertSentTo($this->owner, ShopOrderNotification::class, fn (ShopOrderNotification $notice): bool => $notice->message === ShopOrderNotification::RISKY);
});

it('stops waiting once staff take the money themselves, and shows a refund', function () {
    app(RecordSalesPayment::class)($this->order, $this->owner, PaymentKind::Payment, ['amount' => '300', 'method' => 'mobile']);
    $this->travel(46)->minutes();
    $this->artisan('shop:expire-orders')->assertSuccessful();
    useCompany($this->company);
    expect(shopOrder()['status'])->toBe('processing');

    app(RecordSalesPayment::class)($this->order, $this->owner, PaymentKind::Refund, ['amount' => '300', 'method' => 'mobile']);
    app(CancelSalesOrder::class)($this->order, $this->owner);
    expect(shopOrder())->toMatchArray(['status' => 'cancelled', 'payment' => ['method' => 'sslcommerz', 'status' => 'refunded', 'expires_at' => null]]);
});

it('uses each shop\'s own store and mode', function () {
    Storefront::current()->update(['sslcommerz_sandbox' => false]);
    startPayment()->assertOk();

    Http::assertSent(fn (HttpRequest $request): bool => str_starts_with($request->url(), 'https://securepay.sslcommerz.com/gwprocess/'));
});

it('asks only the store a payment was opened with', function () {
    $payment = openPayment();
    $this->gateway->paid = [$payment->transaction_id];
    Storefront::current()->update(['sslcommerz_store_id' => 'another-store']);
    Http::assertSentCount(1);

    ipn($payment)->assertStatus(400);
    $this->travel(46)->minutes();
    $this->artisan('shop:expire-orders')->assertSuccessful();
    useCompany($this->company);

    // Neither believed nor given up at once: putting the old store back finds the money.
    Http::assertSentCount(1);
    expect(shopOrder()['status'])->toBe('awaiting_payment');
    Storefront::current()->update(['sslcommerz_store_id' => 'the-store']);
    $this->artisan('shop:expire-orders')->assertSuccessful();
    useCompany($this->company);
    expect(shopOrder()['status'])->toBe('processing');
});

it('says when no real money came', function (bool $sandbox, string $message) {
    Storefront::current()->update(['sslcommerz_sandbox' => $sandbox]);
    ipn(openPayment())->assertOk();

    Notification::assertSentToTimes($this->owner, ShopOrderNotification::class, 1);
    Notification::assertSentTo($this->owner, ShopOrderNotification::class, fn (ShopOrderNotification $notice): bool => $notice->message === $message);

    $this->actingAs($this->owner, 'web');
    inAppPanel($this->company);
    $page = Livewire::test(ViewSalesOrder::class, ['record' => $this->order->id]);
    $sandbox ? $page->assertSee(__('shop.order.test_payment')) : $page->assertDontSee(__('shop.order.test_payment'));
})->with([
    'test mode' => [true, ShopOrderNotification::TEST],
    'live' => [false, ShopOrderNotification::NEW_ORDER],
]);

it('bounds what one order can make us ask SSLCommerz', function () {
    // A few visits a minute...
    foreach (range(1, 12) as $visit) {
        $status = startPayment()->status();
        expect($status)->toBe($visit <= ShopPayments::MAX_VISITS ? 200 : 422);
    }
    startPayment()->assertTooManyRequests()->assertJsonPath('error.code', 'too_many_requests')->assertHeader('Retry-After');
    // ...not counting those for another order.
    startPayment(placedShopOrder(['payment_method' => 'sslcommerz']))->assertOk();

    // While it is down, it is waited for once, and an order that can't be paid isn't asked about.
    $this->travel(2)->minutes();
    $this->gateway->down = true;
    $asked = count(Http::recorded());
    api($this->token)->postJson("/api/v1/shop/orders/{$this->order->id}/payment/check")->assertOk();
    expect(count(Http::recorded()) - $asked)->toBeLessThanOrEqual(1);
    app(CancelSalesOrder::class)($this->order, $this->owner);
    $asked = count(Http::recorded());
    startPayment()->assertJsonPath('error.code', 'order_expired');
    expect(count(Http::recorded()))->toBe($asked);
});

it('doesn\'t let one shop\'s waiting orders hold up another\'s', function () {
    openPayment();
    $mine = $this->order;
    // Another shop, whose store never answers.
    shopWithOrders();
    $other = placedShopOrder(['payment_method' => 'sslcommerz'], 'other');
    startPayment($other)->assertOk();
    Storefront::current()->update(['sslcommerz_store_id' => null]);

    $this->travel(46)->minutes();
    useCompany(null);
    $this->artisan('shop:expire-orders')->expectsOutputToContain('Cancelled 1 unpaid')->assertSuccessful();

    expect(SalesOrder::withoutCompanyScope()->findOrFail($mine->id)->status)->toBe(SalesOrderStatus::Cancelled)
        ->and(SalesOrder::withoutCompanyScope()->findOrFail($other->id)->status)->toBe(SalesOrderStatus::Confirmed);
});

it('gives SSLCommerz our public address, not the one the shop called', function () {
    config(['app.url' => 'https://inventory.example']);
    startPayment()->assertOk();

    Http::assertSent(fn (HttpRequest $request): bool => ($request['ipn_url'] ?? null) === 'https://inventory.example/shop/payments/ipn'
        && $request['success_url'] === 'https://inventory.example/shop/payments/return/success');
});

<?php

use App\Actions\Sales\CancelSalesOrder;
use App\Actions\Sales\FulfilSalesOrder;
use App\Actions\Sales\PlaceShopOrder;
use App\Actions\Sales\RecordSalesPayment;
use App\Actions\Sales\ReturnSalesOrder;
use App\Actions\Sales\SalesException;
use App\Actions\Sales\UpdateDelivery;
use App\Enums\ApiAbility;
use App\Enums\CompanyRole;
use App\Enums\DeliveryStatus;
use App\Enums\PaymentKind;
use App\Enums\SalesChannel;
use App\Enums\SalesOrderStatus;
use App\Enums\ShopCouponType;
use App\Enums\WebhookEvent;
use App\Jobs\DeliverWebhook;
use App\Models\Company;
use App\Models\DeliveryZone;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\SalesOrder;
use App\Models\SalesOrderDelivery;
use App\Models\ShopCoupon;
use App\Models\ShopCouponUse;
use App\Models\Storefront;
use App\Models\TaxRate;
use App\Models\Warehouse;
use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use App\Notifications\ShopOrderNotification;
use App\Support\Sales\InvoicePdf;
use App\Webhooks\WebhookUrlGuard;
use Database\Seeders\ShopDemoSeeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;

beforeEach(function () {
    Storage::fake('public');
    Notification::fake();
});

it('answers exactly like the order fixtures of the contract', function (string $locale) {
    (new ShopDemoSeeder)->run();
    $company = Company::query()->where('name', ShopDemoSeeder::COMPANY)->sole();
    useCompany($company);
    $owner = memberWith($company, CompanyRole::Owner);
    $this->token = apiToken($company, [ApiAbility::ShopRead->value, ApiAbility::ShopWrite->value]);
    $id = fn (string $slug): int => ProductVariant::query()->where('sku', shopFixture('products/'.$slug)['data']['variants'][0]['sku'])->sole()->id;
    $place = fn (string $method, ?string $key = null): array => api($this->token)->postJson("/api/v1/shop/orders?locale={$locale}", [
        'items' => [['variant_id' => $id('black-tea'), 'quantity' => '2'], ['variant_id' => $id('miniket-rice'), 'quantity' => '2.5']],
        'zone_id' => DeliveryZone::query()->orderBy('id')->value('id'),
        'coupon' => 'eid10',
        'payment_method' => $method,
        'customer' => ['name' => 'Rahim', 'phone' => '01711000000'],
        'address' => ['line' => 'House 12', 'area' => 'Dhanmondi', 'city' => 'Dhaka'],
        'expected_total' => '451.5',
        'source' => 'web',
    ], ['Idempotency-Key' => $key ?? $method])->assertCreated()->json('data');
    $read = fn (int $order): array => api($this->token)->getJson("/api/v1/shop/orders/{$order}?locale={$locale}")->assertOk()->json('data');
    $like = fn (string $fixture): array => comparable(shopFixture($fixture, $locale)['data']);

    expect(comparable($place('cod')))->toEqual($like('order-cod'));

    $online = $place('sslcommerz');
    expect(comparable($online))->toEqual($like('order-awaiting-payment'));

    // Paid, packed, shipped and delivered, a minute apart.
    $order = SalesOrder::query()->findOrFail($online['id']);
    $this->travel(1)->minutes();
    app(RecordSalesPayment::class)($order, null, PaymentKind::Payment, ['amount' => $order->total, 'method' => 'card']);
    $this->travel(1)->minutes();
    app(UpdateDelivery::class)($order, DeliveryStatus::Packed, []);
    $this->travel(1)->minutes();
    app(FulfilSalesOrder::class)($order, $owner, [], [
        'courier' => 'Pathao', 'tracking_code' => 'PTH-88213',
        'tracking_url' => 'https://merchant.pathao.com/tracking?consignment_id=PTH-88213',
    ]);
    $shipped = $like('order-shipped');
    expect(comparable($read($order->id)))->toEqual($shipped);

    $this->travel(1)->minutes();
    app(UpdateDelivery::class)($order, DeliveryStatus::Delivered, []);
    expect(comparable($read($order->id)))->toEqual($like('order-delivered'));

    ShopCoupon::query()->update(['max_uses_per_phone' => null]);
    $unpaid = SalesOrder::query()->findOrFail($place('sslcommerz', 'third')['id']);
    $this->travel(1)->minutes();
    app(CancelSalesOrder::class)($unpaid, null);
    expect(comparable($read($unpaid->id)))->toEqual($like('order-cancelled'));
})->with(['en', 'bn']);

it('places an order for cash on delivery: stock reserved, delivery charged, staff told', function () {
    $company = shopWithOrders();
    $staff = memberWith($company, CompanyRole::Staff);
    $cashier = memberWith($company, CompanyRole::Cashier);

    $answer = placeShopOrder(['note' => 'Call first'])->assertCreated()
        ->assertJsonPath('data.status', 'processing')
        ->assertJsonPath('data.total.amount', '300.00')
        ->assertJsonPath('data.delivery_charge.amount', '60.00')
        ->assertJsonCount(1, 'data.lines');

    // Who it is for never comes back.
    expect($answer->getContent())->not->toContain('Rahim')->not->toContain('1711')->not->toContain('House 12')->not->toContain('Call first');

    $order = SalesOrder::query()->with(['delivery', 'items.variant.product'])->sole();
    expect($order->channel)->toBe(SalesChannel::Shop)
        ->and($order->status)->toBe(SalesOrderStatus::Confirmed)
        ->and($order->note)->toBe('Call first')
        ->and($order->delivery->phone)->toBe('+8801711000000')
        ->and($order->delivery->getTranslations('zone'))->toEqual(['en' => 'Inside Dhaka', 'bn' => 'ঢাকার ভেতরে'])
        ->and($order->items)->toHaveCount(2)
        ->and($order->items[1]->variant->product->is_online)->toBeFalse()
        ->and(teaLeft())->toBe('8.000');

    Notification::assertSentTo($staff, function (ShopOrderNotification $notice) use ($staff, $order): bool {
        $mail = (string) $notice->toMail($staff)->render();

        // The mail names the order and leads to it, without anything the customer typed.
        expect($notice->message)->toBe(ShopOrderNotification::NEW_ORDER)
            ->and($mail)->toContain($order->number)->toContain("/sales-orders/{$order->id}")->not->toContain('Rahim')
            ->and($notice->toDatabase($staff)['title'])->toContain($order->number);

        return true;
    });
    Notification::assertNotSentTo($cashier, ShopOrderNotification::class);

    // The item delivery is charged with is made once, and comes back if someone deletes it.
    Product::query()->findOrFail($order->items[1]->variant->product_id)->delete();
    placeShopOrder()->assertCreated()->assertJsonPath('data.delivery_charge.amount', '60.00');
    expect(Product::query()->where('name->en', 'Delivery')->count())->toBe(1);
});

it('charges tax inside the price, and nothing for free delivery', function () {
    shopWithOrders();
    $this->tea->product->update(['tax_rate_id' => TaxRate::factory()->create(['rate' => '15'])->id]);
    $this->zone->update(['free_from' => '200']);

    placeShopOrder(['expected_total' => '276'])->assertCreated()
        ->assertJsonPath('data.subtotal.amount', '276.00')
        ->assertJsonPath('data.lines.0.unit_price.amount', '138.00')
        ->assertJsonPath('data.delivery_charge.amount', '0.00')
        ->assertJsonPath('data.total.amount', '276.00');

    $order = SalesOrder::query()->sole();
    expect($order->items()->count())->toBe(1)->and((string) $order->tax_total->getAmount())->toBe('36.00');
});

it('gives the order already placed when a request is repeated', function () {
    shopWithOrders();

    $first = placeShopOrder(key: 'abc')->assertCreated()->assertHeaderMissing('Idempotent-Replayed')->json('data');
    placeShopOrder(key: 'abc')->assertOk()->assertHeader('Idempotent-Replayed', 'true')->assertExactJson(['data' => $first]);
    placeShopOrder(['source' => 'agent'], key: 'abc')->assertConflict()->assertExactJson(shopFixture('../errors/idempotency_key_reused')['body']);
    api($this->token)->postJson('/api/v1/shop/orders', shopOrderBody())->assertBadRequest()->assertJsonPath('error.code', 'idempotency_key_missing');

    expect(SalesOrder::query()->count())->toBe(1);
    Notification::assertSentTimes(ShopOrderNotification::class, 1);
});

it('orders nothing when the total is not what the customer saw, and leaves the key free', function () {
    shopWithOrders();
    $this->tea->update(['price' => '130']);

    $answer = placeShopOrder(key: 'abc')->assertUnprocessable()
        ->assertJsonPath('error.code', 'price_changed')
        ->assertJsonPath('error.quote.total.amount', '320.00')
        ->assertJsonPath('error.quote.ok', true);
    expect(array_keys($answer->json('error.quote')))->toEqualCanonicalizing(array_keys(shopFixture('../errors/price_changed')['body']['error']['quote']))
        ->and($answer->json('error.message'))->toBe(shopFixture('../errors/price_changed')['body']['error']['message'])
        ->and(SalesOrder::query()->count())->toBe(0)
        ->and(teaLeft())->toBe('10.000');

    placeShopOrder(['expected_total' => '320.00'], key: 'abc')->assertCreated();
});

it('refuses what it can\'t sell or deliver', function () {
    shopWithOrders();
    $hidden = shopProduct('Hidden', ['is_online' => false])->variants()->sole();
    $stopped = shopProduct('Stopped', [], ['is_active' => false])->variants()->sole();
    $line = fn (int $id, string $quantity = '1'): array => ['items' => [['variant_id' => $id, 'quantity' => $quantity]]];
    $refused = fn (array $changes, string $code) => placeShopOrder($changes)->assertUnprocessable()->assertJsonPath('error.code', $code);

    expect($refused($line($this->tea->id, '11'), 'insufficient')->json('error.message'))->toBe('Not enough Tea at Main warehouse: 10 available, 11 needed.')
        ->and($refused($line($stopped->id), 'not_sellable')->json('error.message'))->toBe('Stopped is no longer sold.')
        ->and($refused($line($hidden->id), 'not_sellable')->json('error.message'))->not->toContain('Hidden')
        ->and($refused($line($this->tea->id, '1.5'), 'validation_failed')->json('error.fields'))->toHaveKey('items.0.quantity');
    $refused(['zone_id' => 999999], 'zone_unavailable');
    $refused(['coupon' => 'NOPE'], 'coupon_invalid');

    Storefront::current()->update(['cod_enabled' => false, 'sslcommerz_enabled' => false]);
    $refused([], 'payment_unavailable');
    $refused(['payment_method' => 'sslcommerz'], 'payment_unavailable');

    expect(SalesOrder::query()->count())->toBe(0)->and(Product::query()->where('name->en', 'Delivery')->exists())->toBeFalse();
});

it('checks who and where it goes to', function (array $changes, string $field) {
    shopWithOrders();

    expect(placeShopOrder($changes)->assertUnprocessable()->assertJsonPath('error.code', 'validation_failed')->json('error.fields'))->toHaveKey($field);
})->with([
    'no name' => [['customer' => ['phone' => '01711000000']], 'customer.name'],
    'two lines in a name' => [['customer' => ['name' => "A\nB", 'phone' => '01711000000']], 'customer.name'],
    'landline' => [['customer' => ['name' => 'A', 'phone' => '029876543']], 'customer.phone'],
    'bad email' => [['customer' => ['name' => 'A', 'phone' => '01711000000', 'email' => 'x']], 'customer.email'],
    'no address' => [['address' => []], 'address'],
    'no area' => [['address' => ['line' => 'x', 'city' => 'x']], 'address.area'],
    'card' => [['payment_method' => 'card'], 'payment_method'],
    'negative total' => [['expected_total' => '-1'], 'expected_total'],
    'unknown source' => [['source' => 'phone'], 'source'],
]);

it('sells the last one once', function () {
    shopWithOrders();
    $one = ['items' => [['variant_id' => $this->tea->id, 'quantity' => '10']], 'expected_total' => '1260'];

    placeShopOrder($one)->assertCreated();
    placeShopOrder($one)->assertUnprocessable()->assertJsonPath('error.code', 'insufficient');
});

it('counts a coupon\'s uses, and gives them back when an order is cancelled', function () {
    shopWithOrders();
    ShopCoupon::query()->create(['code' => 'ONCE', 'type' => ShopCouponType::Percent, 'percent' => '10', 'max_uses' => 2, 'max_uses_per_phone' => 1]);
    $with = fn (string $phone): array => ['coupon' => 'once', 'expected_total' => '276', 'customer' => ['name' => 'A', 'phone' => $phone]];

    $order = placedShopOrder($with('01711000000'));
    expect($order->delivery->coupon)->toBe('ONCE');
    // The same person, writing the number another way.
    placeShopOrder($with('+880 1711-000000'))->assertUnprocessable()->assertJsonPath('error.code', 'coupon_used_up');
    placeShopOrder($with('01811000000'))->assertCreated();
    placeShopOrder($with('01911000000'))->assertUnprocessable()->assertJsonPath('error.code', 'coupon_used_up');

    app(CancelSalesOrder::class)($order, null);
    expect(ShopCouponUse::query()->count())->toBe(1);
    placeShopOrder($with('01711000000'))->assertCreated();
});

it('finds an order by number and phone, and doesn\'t say which was wrong', function () {
    shopWithOrders();
    $order = placedShopOrder();
    $track = fn (string $number, string $phone) => api($this->token)->postJson('/api/v1/shop/orders/track', ['number' => $number, 'phone' => $phone]);

    $track($order->number, '৮৮০১৭১১০০০০০০')->assertOk()->assertJsonPath('data.id', $order->id);

    $wrong = $track($order->number, '01711000001')->assertNotFound()->assertExactJson(shopFixture('../errors/not_found')['body']);
    expect($track('SO-999999', '01711000000')->assertNotFound()->json())->toBe($wrong->json())
        ->and($track($order->number, 'x')->assertNotFound()->json())->toBe($wrong->json());
});

it('shows only the company\'s own shop orders', function () {
    $other = Company::factory()->create();
    $theirs = asCompany($other, fn () => SalesOrder::query()->forceCreate(['warehouse_id' => Warehouse::factory()->create()->id, 'currency' => 'BDT', 'ordered_on' => today(), 'channel' => SalesChannel::Shop]));
    shopWithOrders();
    $manual = SalesOrder::query()->create(['warehouse_id' => $this->warehouse->id, 'currency' => 'BDT', 'ordered_on' => today()]);
    $shop = placedShopOrder();

    foreach ([$theirs, $manual] as $order) {
        api($this->token)->getJson("/api/v1/shop/orders/{$order->id}")->assertNotFound();
        api($this->token)->postJson("/api/v1/shop/orders/{$order->id}/payment", ['return_url' => 'https://shop.example/x'])->assertNotFound();
        api($this->token)->postJson("/api/v1/shop/orders/{$order->id}/payment/check")->assertNotFound();
    }

    // Nor does the general API show them.
    $all = apiToken($this->company);
    api($all)->getJson("/api/v1/orders/{$shop->id}")->assertNotFound();
    api($all)->postJson("/api/v1/orders/{$shop->id}/cancel")->assertNotFound();
});

it('needs the right ability, an open shop and a paid-up company', function () {
    $company = shopWithOrders();
    $order = placedShopOrder();
    $write = $this->token;

    $this->token = apiToken($company, [ApiAbility::ShopRead->value]);
    placeShopOrder()->assertForbidden()->assertJsonPath('error.code', 'missing_ability');
    api($this->token)->postJson("/api/v1/shop/orders/{$order->id}/payment")->assertForbidden();
    api($this->token)->getJson("/api/v1/shop/orders/{$order->id}")->assertOk();

    $this->token = $write;
    onPlan($company, 'business', '-1 month');
    placeShopOrder()->assertForbidden()->assertJsonPath('error.code', 'read_only');
    api($write)->postJson('/api/v1/shop/orders/track', ['number' => $order->number, 'phone' => '01711000000'])->assertOk();
    api($write)->postJson("/api/v1/shop/orders/{$order->id}/payment/check")->assertOk();

    Storefront::current()->update(['is_open' => false]);
    api($write)->getJson("/api/v1/shop/orders/{$order->id}")->assertNotFound()->assertJsonPath('error.code', 'shop_closed');
});

it('follows the parcel: a step back forgets the later ones, and a full return ends it', function () {
    $company = shopWithOrders();
    $user = memberWith($company, CompanyRole::Manager);
    $order = placedShopOrder();
    $update = app(UpdateDelivery::class);
    $status = fn (): array => api($this->token)->getJson("/api/v1/shop/orders/{$order->id}")->json('data');

    expect(fn () => $update($order, DeliveryStatus::Shipped, []))->toThrow(SalesException::class);
    $update($order, DeliveryStatus::Packed, []);
    $update($order, DeliveryStatus::Pending, []);
    expect($status()['delivery']['status'])->toBe('pending')->and(array_column($status()['timeline'], 'event'))->toBe(['placed']);

    app(FulfilSalesOrder::class)($order, $user);
    expect(fn () => $update($order, DeliveryStatus::Packed, []))->toThrow(SalesException::class);
    $update($order, DeliveryStatus::Delivered, ['courier' => 'Redx']);
    expect($status()['status'])->toBe('delivered');

    $order->refresh();
    $item = $order->items()->where('product_variant_id', $this->tea->id)->sole();
    app(ReturnSalesOrder::class)($order, $user, [], [['sales_order_item_id' => $item->id, 'quantity' => '1']]);
    expect($status()['status'])->toBe('delivered');
    app(ReturnSalesOrder::class)($order, $user, [], [['sales_order_item_id' => $item->id, 'quantity' => '1']]);

    expect($status()['status'])->toBe('returned')
        ->and($status()['delivery']['status'])->toBe('returned')
        ->and($order->delivery()->sole()->choices())->toBe([])
        ->and(teaLeft())->toBe('10.000');
});

it('tells the shop when the delivery changes, once and without the customer', function () {
    $company = shopWithOrders();
    $user = memberWith($company, CompanyRole::Manager);
    Queue::fake([DeliverWebhook::class]);
    WebhookUrlGuard::resolveUsing(fn (): array => ['93.184.216.34']);
    WebhookEndpoint::query()->create(['url' => 'https://shop.example/hooks', 'events' => [WebhookEvent::OrderDeliveryChanged->value]]);

    $order = placedShopOrder();
    app(FulfilSalesOrder::class)($order, $user, [], ['courier' => 'Pathao', 'tracking_code' => 'PTH-88213']);
    app(UpdateDelivery::class)($order, DeliveryStatus::Shipped, ['courier' => 'Pathao']);
    WebhookUrlGuard::resolveUsing(null);

    $delivery = WebhookDelivery::query()->sole();
    $fixture = shopFixture('order.delivery_changed', 'webhooks');
    expect($delivery->payload['data']['delivery']['status'])->toBe('shipped')
        ->and(array_keys($delivery->payload['data']))->toEqualCanonicalizing(array_keys($fixture['data']))
        ->and(array_keys($delivery->payload['data']['delivery']))->toEqualCanonicalizing(array_keys($fixture['data']['delivery']))
        ->and(json_encode($delivery->payload))->not->toContain('Rahim')->not->toContain('1711');
});

it('puts the customer on the invoice', function () {
    $company = shopWithOrders();
    $invoice = app(FulfilSalesOrder::class)(placedShopOrder(), memberWith($company, CompanyRole::Manager));

    $html = view('pdf.invoice', [
        'invoice' => $invoice, 'order' => $invoice->salesOrder, 'company' => $company, 'logo' => null, 'hasDiscount' => false,
        'lines' => [], 'totals' => [], 'total' => '', 'settlement' => [], 'balance' => '',
    ])->render();

    expect($html)->toContain('Rahim Uddin')->toContain('House 12, Road 5, Dhanmondi, Dhaka')
        ->and(app(InvoicePdf::class)->render($invoice, $company))->toStartWith('%PDF');
    expect(SalesOrderDelivery::query()->sole()->status)->toBe(DeliveryStatus::Shipped);
});

it('takes only so many orders at once for one phone number', function () {
    shopWithOrders();
    receiveStock($this->tea, $this->warehouse, '100');
    // A customer the shop knows: an earlier order arrived.
    app(FulfilSalesOrder::class)($first = placedShopOrder(key: 'first'), memberWith($this->company, CompanyRole::Manager));
    app(UpdateDelivery::class)($first, DeliveryStatus::Delivered, []);
    $orders = array_map(fn (int $n): SalesOrder => placedShopOrder(key: "order-{$n}"), range(1, PlaceShopOrder::MAX_OPEN_PER_PHONE));

    placeShopOrder(key: 'one-more')->assertUnprocessable()->assertExactJson(shopFixture('../errors/too_many_orders')['body']);
    // Repeating an order is not another one, and other people can order.
    placeShopOrder(key: 'order-1')->assertOk();
    placeShopOrder(['customer' => ['name' => 'Karim', 'phone' => '01811000000']], 'other')->assertCreated();

    app(CancelSalesOrder::class)($orders[0], null);
    placeShopOrder(key: 'one-more')->assertCreated();
});

it('lets a phone number nobody knows have two cash orders waiting', function () {
    shopWithOrders();
    receiveStock($this->tea, $this->warehouse, '100');
    placedShopOrder();
    $second = placedShopOrder();

    // Other ways of writing the number are the same number.
    placeShopOrder(['customer' => ['name' => 'Rahim', 'phone' => '+880 1711 000000']])->assertUnprocessable()->assertJsonPath('error.code', 'too_many_orders');
    expect(teaLeft())->toBe('106.000');

    // An online order holds stock only until its payment is due.
    placeShopOrder(['payment_method' => 'sslcommerz'])->assertCreated();

    // Money makes the number known.
    app(RecordSalesPayment::class)($second, null, PaymentKind::Payment, ['amount' => '300', 'method' => 'cash']);
    placeShopOrder()->assertCreated();
});

it('takes the orders of one phone number one at a time', function () {
    shopWithOrders();
    Sleep::fake(syncWithCarbon: true);
    $lock = Cache::lock("shop-order:{$this->company->id}:+8801711000000", 60);
    expect($lock->get())->toBeTrue();

    // Another order of this number takes too long. It may be this very one, sent before, so this is no refusal.
    placeShopOrder(key: 'slow')->assertServiceUnavailable()->assertJsonPath('error.code', 'server_error');
    expect(SalesOrder::query()->count())->toBe(0);

    $lock->release();
    placeShopOrder(key: 'slow')->assertCreated();
    placeShopOrder(key: 'slow')->assertOk()->assertHeader('Idempotent-Replayed', 'true');
    expect(SalesOrder::query()->count())->toBe(1);
});

it('does not let strangers keep a customer from tracking', function () {
    shopWithOrders();
    $order = placedShopOrder();
    $track = fn (string $number, ?string $visitor) => api($this->token)->postJson('/api/v1/shop/orders/track', ['number' => $number, 'phone' => '01711000000', 'visitor' => $visitor]);

    foreach (range(1, 10) as $try) {
        $track("SO-9{$try}", 'stranger')->assertNotFound();
    }

    $track($order->number, 'stranger')->assertTooManyRequests()->assertHeader('Retry-After');
    $track($order->number, null)->assertTooManyRequests();
    $track($order->number, 'customer')->assertOk();

    // Changing visitors gives one try each, not ten more.
    $track('SO-999', 'another')->assertNotFound();
    $track($order->number, 'another')->assertTooManyRequests();
    $track($order->number, 'customer')->assertOk();

    foreach (['', '1.2.3.4', str_repeat('a', 65)] as $bad) {
        $track($order->number, $bad)->assertStatus($bad === '' ? 429 : 422);
    }
});

it('stops someone trying order numbers for a phone number', function () {
    shopWithOrders();
    $order = placedShopOrder();
    $track = fn (string $number, string $phone = '01711000000') => api($this->token)->postJson('/api/v1/shop/orders/track', ['number' => $number, 'phone' => $phone]);

    // Looking at one's own order is never too often.
    foreach (range(1, 11) as $time) {
        $track($order->number)->assertOk();
    }
    foreach (range(1, 10) as $try) {
        $track("SO-9{$try}")->assertNotFound();
    }
    $track($order->number)->assertTooManyRequests()->assertHeader('Retry-After');
    $track('SO-1', '01811000000')->assertNotFound();

    $this->travel(11)->minutes();
    $track($order->number)->assertOk();
});

it('counts browsing and ordering apart', function () {
    shopWithOrders();
    config(['plans.plans.business.api_requests_per_minute' => 2]);

    foreach ([200, 200, 429] as $status) {
        api($this->token)->getJson('/api/v1/shop/categories')->assertStatus($status);
    }
    placeShopOrder()->assertCreated();
});

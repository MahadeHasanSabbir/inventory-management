<?php

use App\Enums\ApiAbility;
use App\Enums\ShopCouponType;
use App\Enums\ShopPageType;
use App\Enums\SubscriptionStatus;
use App\Models\Company;
use App\Models\Customer;
use App\Models\DeliveryZone;
use App\Models\ProductVariant;
use App\Models\SalesOrder;
use App\Models\ShopBanner;
use App\Models\ShopCoupon;
use App\Models\ShopCouponUse;
use App\Models\ShopPage;
use App\Models\Storefront;
use App\Models\TaxRate;
use App\Models\Unit;
use App\Models\Warehouse;
use Database\Seeders\ShopDemoSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    Storage::fake('public');
});

/**
 * Price a cart: [variant id => quantity].
 */
function quoteCart(array $items, array $more = []): TestResponse
{
    return api(test()->token)->postJson('/api/v1/shop/quote', [
        'items' => array_map(fn (int $id, string $quantity): array => ['variant_id' => $id, 'quantity' => $quantity], array_keys($items), $items),
        ...$more,
    ]);
}

it('answers exactly like the fixtures of the contract', function () {
    (new ShopDemoSeeder)->run();
    $company = Company::query()->where('name', ShopDemoSeeder::COMPANY)->sole();
    useCompany($company);
    $token = apiToken($company, [ApiAbility::ShopRead->value]);
    foreach (['en', 'bn'] as $locale) {
        $get = fn (string $path): array => api($token)->getJson("/api/v1/shop/{$path}?locale={$locale}")->assertOk()->json('data');

        expect(comparable($get('')))->toEqual(comparable(shopFixture('shop', $locale)['data']))
            ->and(comparable($get('pages')))->toEqual(comparable(shopFixture('pages', $locale)['data']));

        foreach (shopFixture('pages', $locale)['data'] as $page) {
            expect(comparable($get('pages/'.$page['slug'])))->toEqual(comparable(shopFixture('pages/'.$page['slug'], $locale)['data']));
        }

        // The fixture's cart, with this database's ids. Its products are taxed; the demo's are not.
        $id = fn (string $sku): int => ProductVariant::query()->where('sku', $sku)->sole()->id;
        $quote = function (array $body, string $fixture) use ($token, $locale): void {
            $strip = function (array $quote): array {
                unset($quote['tax_included']);
                $quote['lines'] = array_map(fn (array $line): array => [...$line, 'variant_id' => 'id'], $quote['lines']);

                return comparable($quote);
            };
            $actual = api($token)->postJson("/api/v1/shop/quote?locale={$locale}", $body)->assertOk()->json('data');

            expect($strip($actual))->toEqual($strip(shopFixture($fixture, $locale)['data']));
        };
        $tea = shopFixture('products/black-tea')['data']['variants'][0]['sku'];
        $rice = shopFixture('products/miniket-rice')['data']['variants'][0]['sku'];
        $lentils = shopFixture('products/red-lentils')['data']['variants'][0]['sku'];

        $quote(['items' => [['variant_id' => $id($tea), 'quantity' => '2'], ['variant_id' => $id($rice), 'quantity' => '2.5']], 'zone_id' => DeliveryZone::query()->orderBy('id')->value('id'), 'coupon' => 'eid10'], 'quote');
        $quote(['items' => [['variant_id' => $id($tea), 'quantity' => '1'], ['variant_id' => $id($lentils), 'quantity' => '1'], ['variant_id' => 999999, 'quantity' => '1']], 'coupon' => 'OLD5'], 'quote-problems');
    }
});

it('says the shop is closed while it is switched off, whatever is asked', function () {
    shopCompany();

    foreach ([fn () => Storefront::current()->update(['is_open' => false]), fn () => Storefront::query()->delete()] as $close) {
        $close();

        foreach (['', 'products', 'categories', 'filters', 'pages', 'products/x', 'pages/x'] as $path) {
            api($this->token)->getJson('/api/v1/shop/'.$path)->assertNotFound()->assertJsonPath('error.code', 'shop_closed');
        }

        quoteCart([1 => '1'])->assertNotFound()->assertJsonPath('error.code', 'shop_closed');
    }
});

it('never shows the payment password', function () {
    shopCompany();
    Storefront::current()->update(['sslcommerz_enabled' => true, 'sslcommerz_store_id' => 'the-store', 'sslcommerz_store_password' => 'top-secret']);

    $answer = api($this->token)->getJson('/api/v1/shop')->assertJsonPath('data.payment_methods', ['cod', 'sslcommerz'])->getContent();

    expect($answer)->not->toContain('top-secret')->not->toContain('the-store')
        ->and(DB::table('storefronts')->value('sslcommerz_store_password'))->not->toContain('top-secret')
        ->and(DB::table('activity_log')->get()->toJson())->not->toContain('top-secret');
});

it('offers online payment only with a store to pay to', function () {
    shopCompany();
    Storefront::current()->update(['cod_enabled' => false, 'sslcommerz_enabled' => true]);

    api($this->token)->getJson('/api/v1/shop')->assertJsonPath('data.payment_methods', []);
});

it('shows only banners, areas and pages that are on now', function () {
    shopCompany();
    ShopBanner::query()->create(['title' => ['en' => 'Second'], 'position' => 2, 'starts_at' => now()->subDay(), 'ends_at' => now()->addDay()]);
    ShopBanner::query()->create(['title' => ['en' => 'First'], 'position' => 1]);
    ShopBanner::query()->create(['title' => ['en' => 'Off'], 'is_active' => false]);
    ShopBanner::query()->create(['title' => ['en' => 'Over'], 'ends_at' => now()->subMinute()]);
    ShopBanner::query()->create(['title' => ['en' => 'Later'], 'starts_at' => now()->addMinute()]);
    DeliveryZone::query()->create(['name' => ['en' => 'Dhaka'], 'charge' => '60']);
    DeliveryZone::query()->create(['name' => ['en' => 'Moon'], 'charge' => '60', 'is_active' => false]);
    ShopPage::query()->create(['title' => ['en' => 'About'], 'published_at' => now(), 'in_menu' => true]);
    ShopPage::query()->create(['title' => ['en' => 'News'], 'type' => ShopPageType::Post, 'published_at' => now()]);
    ShopPage::query()->create(['title' => ['en' => 'Draft'], 'in_menu' => true]);
    ShopPage::query()->create(['title' => ['en' => 'Soon'], 'published_at' => now()->addHour(), 'in_menu' => true]);

    $shop = api($this->token)->getJson('/api/v1/shop')->json('data');

    expect(array_column($shop['banners'], 'title'))->toBe(['First', 'Second'])
        ->and(array_column($shop['delivery_zones'], 'name'))->toBe(['Dhaka'])
        ->and(array_column($shop['menu_pages'], 'slug'))->toBe(['about'])
        ->and(api($this->token)->getJson('/api/v1/shop/pages')->json('data.*.slug'))->toBe(['news', 'about'])
        ->and(api($this->token)->getJson('/api/v1/shop/pages?type=post')->json('data.*.slug'))->toBe(['news']);
    api($this->token)->getJson('/api/v1/shop/pages?type=secret')->assertUnprocessable();
    api($this->token)->getJson('/api/v1/shop/pages/draft')->assertNotFound()->assertJsonPath('error.code', 'not_found');
    api($this->token)->getJson('/api/v1/shop/pages/soon')->assertNotFound();
});

it('never shows another company\'s shop, pages, areas or coupons', function () {
    $theirs = asCompany(Company::factory()->create(), function () {
        Storefront::query()->create(['name' => 'Theirs', 'is_open' => true]);
        ShopPage::query()->create(['title' => ['en' => 'Theirs'], 'published_at' => now(), 'in_menu' => true]);
        ShopCoupon::query()->create(['code' => 'THEIRS', 'percent' => '50']);
        $product = shopProduct('Their product');

        return [DeliveryZone::query()->create(['name' => ['en' => 'Theirs'], 'charge' => '1'])->id, $product->variants()->sole()->id];
    });
    shopCompany();
    $mine = shopProduct('Mine')->variants()->sole()->id;

    api($this->token)->getJson('/api/v1/shop')->assertJsonPath('data.name', 'Test shop')->assertJsonPath('data.menu_pages', [])->assertJsonPath('data.delivery_zones', []);
    api($this->token)->getJson('/api/v1/shop/pages/theirs')->assertNotFound();
    quoteCart([$mine => '1'], ['zone_id' => $theirs[0]])->assertUnprocessable()->assertJsonPath('error.code', 'zone_unavailable');
    quoteCart([$mine => '1', $theirs[1] => '1'], ['coupon' => 'THEIRS'])
        ->assertJsonPath('data.coupon.reason', 'coupon_invalid')
        ->assertJsonPath('data.lines.1.reason', 'not_found')
        ->assertJsonPath('data.lines.1.name', null);
});

it('removes anything unsafe from page text', function () {
    shopCompany();
    ShopPage::query()->create(['title' => ['en' => 'Hack'], 'published_at' => now(), 'body' => ['en' => <<<'HTML'
        <h2 onclick="x()" style="color:red" class="a">Hi</h2><script>alert(1)</script><style>p{}</style>
        <p><a href="javascript:alert(1)">bad</a> <a href="/product/tea" target="_blank">good</a> <a href="https://example.com">out</a></p>
        <iframe src="https://evil.example"></iframe><form><input name="a"></form><img src="x" onerror="alert(1)"><div><p>kept</p></div>
        HTML]]);

    $html = api($this->token)->getJson('/api/v1/shop/pages/hack')->json('data.html');

    expect($html)->toContain('<h2>Hi</h2>', '<a>bad</a>', '<a href="/product/tea">good</a>', '<a href="https://example.com">out</a>', '<p>kept</p>')
        ->not->toMatch('/script|style|onclick|onerror|javascript|iframe|<form|<input|<img|<div|class=/i');
});

it('prices a cart as the order will be, tax included', function () {
    shopCompany();
    $tax = TaxRate::factory()->create(['rate' => '15']);
    $taxed = shopProduct('Taxed', ['tax_rate_id' => $tax->id], ['price' => '99.99'])->variants()->sole();
    $plain = shopProduct('Plain', [], ['price' => '33.33'])->variants()->sole();
    ShopCoupon::query()->create(['code' => 'OFF', 'percent' => '7.5']);
    $zone = DeliveryZone::query()->create(['name' => ['en' => 'Dhaka'], 'charge' => '60']);

    $quote = quoteCart([$taxed->id => '3', $plain->id => '1'], ['zone_id' => $zone->id, 'coupon' => ' off '])->assertOk()->json('data');

    // 299.97 + 45.00 tax; 33.33. With 7.5% off: 277.47 + 41.62; 30.83.
    expect($quote['lines'][0]['unit_price']['amount'])->toBe('114.99')
        ->and($quote['lines'][0]['line_total']['amount'])->toBe('344.97')
        ->and($quote['subtotal']['amount'])->toBe('378.30')
        ->and($quote['discount']['amount'])->toBe('28.38')
        ->and($quote['delivery']['amount'])->toBe('60.00')
        ->and($quote['tax_included']['amount'])->toBe('41.62')
        ->and($quote['total']['amount'])->toBe('409.92')
        ->and($quote['coupon'])->toMatchArray(['code' => 'OFF', 'ok' => true])
        ->and($quote['ok'])->toBeTrue();
});

it('delivers free from the set amount after discount, or with a coupon', function () {
    shopCompany();
    $variant = shopProduct('Tea', [], ['price' => '100'])->variants()->sole()->id;
    $zone = DeliveryZone::query()->create(['name' => ['en' => 'Dhaka'], 'charge' => '60', 'free_from' => '1000']);
    ShopCoupon::query()->create(['code' => 'OFF10', 'percent' => '10']);
    ShopCoupon::query()->create(['code' => 'SHIP', 'type' => ShopCouponType::FreeDelivery]);
    $delivery = fn (string $quantity, array $more = []): ?string => quoteCart([$variant => $quantity], ['zone_id' => $zone->id, ...$more])->assertOk()->json('data.delivery.amount');

    expect($delivery('9'))->toBe('60.00')
        ->and($delivery('10'))->toBe('0.00')
        ->and($delivery('10', ['coupon' => 'OFF10']))->toBe('60.00')
        ->and($delivery('1', ['coupon' => 'SHIP']))->toBe('0.00')
        ->and($delivery('1', ['zone_id' => null]))->toBeNull();

    $zone->update(['is_active' => false]);
    quoteCart([$variant => '1'], ['zone_id' => $zone->id])->assertUnprocessable()->assertJsonPath('error.code', 'zone_unavailable');
});

it('says what is wrong with a line and leaves it out of the total', function () {
    shopCompany();
    $warehouse = Warehouse::ensureDefaultFor($this->company);
    $kg = Unit::factory()->create(['allows_decimal' => true]);
    $pcs = Unit::factory()->create(['allows_decimal' => false]);
    $good = shopProduct('Good', ['unit_id' => $kg->id])->variants()->sole();
    $whole = shopProduct('Whole', ['unit_id' => $pcs->id])->variants()->sole();
    $inactive = shopProduct('Inactive', ['is_active' => false])->variants()->sole();
    $offline = shopProduct('Offline', ['is_online' => false])->variants()->sole();
    $deleted = tap(shopProduct('Deleted'))->delete()->variants()->withTrashed()->sole();
    $short = shopProduct('Short', ['track_stock' => true])->variants()->sole();
    receiveStock($short, $warehouse, '2');

    $quote = quoteCart([$good->id => '1.5', $whole->id => '1.5', $inactive->id => '1', $offline->id => '1', $deleted->id => '1', $short->id => '3'])->assertOk()->json('data');

    expect(array_column($quote['lines'], 'reason'))->toBe([null, 'quantity_step', 'not_sellable', 'not_found', 'not_found', 'insufficient'])
        ->and($quote['lines'][5]['available'])->toBe('2.000')
        ->and($quote['lines'][3]['name'])->toBeNull()
        ->and($quote['subtotal']['amount'])->toBe('150.00')
        ->and($quote['ok'])->toBeFalse();
});

it('checks a coupon', function (array $coupon, ?string $reason, string $phone = '01711000000') {
    shopCompany();
    $variant = shopProduct('Tea', [], ['price' => '500'])->variants()->sole()->id;
    $saved = ShopCoupon::query()->create(['code' => 'CODE', 'percent' => '10', ...$coupon]);
    $order = SalesOrder::query()->create(['customer_id' => Customer::factory()->create()->id, 'warehouse_id' => Warehouse::ensureDefaultFor($this->company)->id, 'currency' => 'BDT', 'ordered_on' => today()]);
    ShopCouponUse::query()->create(['shop_coupon_id' => $saved->id, 'sales_order_id' => $order->id, 'phone' => '+8801711000000']);

    quoteCart([$variant => '1'], ['coupon' => 'code', 'phone' => $phone])
        ->assertOk()
        ->assertJsonPath('data.coupon.reason', $reason)
        ->assertJsonPath('data.ok', $reason === null)
        ->assertJsonPath('data.discount.amount', $reason === null ? '50.00' : '0.00');
})->with([
    'fine' => [[], null],
    'switched off' => [['is_active' => false], 'coupon_invalid'],
    'not started' => [fn () => ['starts_at' => now()->addHour()], 'coupon_invalid'],
    'over' => [fn () => ['ends_at' => now()->subMinute()], 'coupon_expired'],
    'used up' => [['max_uses' => 1], 'coupon_used_up'],
    'uses left' => [['max_uses' => 2], null],
    'used by this customer' => [['max_uses_per_phone' => 1], 'coupon_used_up', '+880 1711-000000'],
    'used by another customer' => [['max_uses_per_phone' => 1], null, '01811000000'],
    'too small an order' => [['minimum' => '500.01'], 'coupon_minimum_not_met'],
    'just enough' => [['minimum' => '500'], null],
]);

it('refuses a cart it cannot read', function (array $body, string $field) {
    shopCompany();

    api($this->token)->postJson('/api/v1/shop/quote', $body)
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'validation_failed')
        ->assertJsonStructure(['error' => ['fields' => [$field]]]);
})->with([
    [['items' => []], 'items'],
    [['items' => [['variant_id' => 1, 'quantity' => '0']]], 'items.0.quantity'],
    [['items' => [['variant_id' => 1, 'quantity' => '101']]], 'items.0.quantity'],
    [['items' => [['variant_id' => 1, 'quantity' => '1'], ['variant_id' => 1, 'quantity' => '1']]], 'items.1.variant_id'],
    [['items' => [['variant_id' => 1, 'quantity' => '1']], 'phone' => '12345'], 'phone'],
]);

it('lets a company that has not paid price carts, but only with the ability', function () {
    $company = shopCompany();
    $variant = shopProduct('Tea')->variants()->sole()->id;
    api(apiToken($company, [ApiAbility::ShopWrite->value]))->postJson('/api/v1/shop/quote', ['items' => [['variant_id' => $variant, 'quantity' => '1']]])->assertForbidden();

    onPlan($company, 'business', '-60 days', SubscriptionStatus::PastDue);
    expect($company->fresh()->billing()->isLocked())->toBeTrue();
    quoteCart([$variant => '1'])->assertOk();
});

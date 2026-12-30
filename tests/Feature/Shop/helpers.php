<?php

use App\Enums\ApiAbility;
use App\Enums\CompanyRole;
use App\Models\Company;
use App\Models\DeliveryZone;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\SalesOrder;
use App\Models\Storefront;
use App\Models\Warehouse;
use App\Services\Inventory\SellableStock;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/**
 * A company whose shop can be read, and a token for it.
 */
function shopCompany(array $attributes = []): Company
{
    [$company] = companyWithMember(CompanyRole::Owner, ['base_currency' => 'BDT', ...$attributes]);
    onPlan($company, 'business');
    useCompany($company);
    Storefront::query()->create(['name' => 'Test shop', 'is_open' => true]);

    test()->company = $company;
    test()->token = apiToken($company, [ApiAbility::ShopRead->value]);

    return $company;
}

/**
 * A product in the shop with one variant.
 */
function shopProduct(string $name, array $attributes = [], array $variant = []): Product
{
    $product = Product::factory()->create(['name' => ['en' => $name], 'is_online' => true, 'track_stock' => false, ...$attributes]);
    ProductVariant::factory()->for($product)->create(['price' => '100', ...$variant]);

    return $product;
}

/**
 * A shop that takes orders: in stock at Main warehouse, delivering to Dhaka
 * for 60, paid on delivery or through SSLCommerz's sandbox.
 */
function shopWithOrders(): Company
{
    $company = shopCompany();
    Storefront::current()->update([
        'url' => 'https://shop.example', 'email' => 'shop@example.com',
        'sslcommerz_enabled' => true, 'sslcommerz_store_id' => 'the-store', 'sslcommerz_store_password' => 'top-secret',
    ]);
    test()->token = apiToken($company, [ApiAbility::ShopRead->value, ApiAbility::ShopWrite->value]);
    test()->warehouse = Warehouse::factory()->create(['name' => 'Main warehouse', 'code' => 'MAIN']);
    test()->zone = DeliveryZone::query()->create(['name' => ['en' => 'Inside Dhaka', 'bn' => 'ঢাকার ভেতরে'], 'charge' => '60']);
    test()->tea = shopProduct('Tea', ['track_stock' => true], ['price' => '120'])->variants()->sole();
    receiveStock(test()->tea, test()->warehouse, '10');

    return $company;
}

/**
 * The body of an order: two teas to Dhaka, 300 in all, unless told otherwise.
 */
function shopOrderBody(array $changes = []): array
{
    return array_replace([
        'items' => [['variant_id' => test()->tea->id, 'quantity' => '2']],
        'zone_id' => test()->zone->id,
        'coupon' => null,
        'payment_method' => 'cod',
        'customer' => ['name' => 'Rahim Uddin', 'phone' => '01711-000000', 'email' => null],
        'address' => ['line' => 'House 12, Road 5', 'area' => 'Dhanmondi', 'city' => 'Dhaka'],
        'note' => null,
        'expected_total' => '300.00',
        'source' => 'web',
    ], $changes);
}

function placeShopOrder(array $changes = [], ?string $key = null): TestResponse
{
    return api(test()->token)->postJson('/api/v1/shop/orders', shopOrderBody($changes), ['Idempotency-Key' => $key ?? (string) Str::uuid()]);
}

/**
 * Place an order and get it from the database.
 */
function placedShopOrder(array $changes = [], ?string $key = null): SalesOrder
{
    return SalesOrder::query()->findOrFail(placeShopOrder($changes, $key)->assertCreated()->json('data.id'));
}

/**
 * How many teas can still be sold.
 */
function teaLeft(): string
{
    return (string) app(SellableStock::class)->totals([test()->tea->id])[test()->tea->id];
}

/**
 * Slugs of a product list, in order.
 */
function shopSlugs(string $query = ''): array
{
    return api(test()->token)->getJson('/api/v1/shop/products'.$query)->assertOk()->json('data.*.slug');
}

/**
 * An answer without what differs between a fixture and a database: ids, times
 * and the folder of pictures.
 */
function comparable(mixed $value, string|int|null $key = null): mixed
{
    if (is_array($value)) {
        return collect($value)->map(comparable(...))->all();
    }

    return match (true) {
        in_array($key, ['id', 'parent_id', 'category_id', 'default_variant_id'], true) => $value === null ? null : 'id',
        in_array($key, ['updated_at', 'placed_at', 'expires_at', 'at'], true) => $value === null ? null : 'time',
        $key === 'number' => 'number',
        $key === 'url' => basename((string) $value),
        $key === 'srcset' => $value === null ? null : preg_replace('~\S*/~', '', (string) $value),
        default => $value,
    };
}

/**
 * An example answer of the contract, or a notice (from "webhooks").
 */
function shopFixture(string $name, string $folder = 'en'): array
{
    return json_decode((string) file_get_contents(base_path("docs/shop-api/fixtures/{$folder}/{$name}.json")), true, flags: JSON_THROW_ON_ERROR);
}

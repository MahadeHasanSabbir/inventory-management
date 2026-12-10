<?php

use App\Enums\ApiAbility;
use App\Enums\CompanyRole;
use App\Enums\TrackingMode;
use App\Models\Batch;
use App\Models\Category;
use App\Models\ExchangeRate;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\TaxRate;
use App\Models\Warehouse;

beforeEach(function () {
    [$this->company] = companyWithMember(CompanyRole::Owner, ['base_currency' => 'BDT']);
    useCompany($this->company);
    $this->main = Warehouse::factory()->create(['code' => 'MAIN', 'name' => 'Main']);
    $this->token = apiToken($this->company, [ApiAbility::CatalogRead->value, ApiAbility::StockRead->value]);
});

it('lists categories parents first, with translations on request', function () {
    $food = Category::factory()->create(['name' => ['en' => 'Food', 'bn' => 'খাবার']]);
    $drinks = Category::factory()->create(['name' => ['en' => 'Drinks'], 'parent_id' => $food->id]);

    api($this->token)->getJson('/api/v1/categories?include=translations&locale=bn')
        ->assertOk()
        ->assertJsonPath('data.0.id', $food->id)
        ->assertJsonPath('data.0.name', 'খাবার')
        ->assertJsonPath('data.0.translations.name.en', 'Food')
        ->assertJsonPath('data.0.translations.name.bn', 'খাবার')
        ->assertJsonPath('data.1.parent_id', $food->id)
        // No Bangla name: English instead.
        ->assertJsonPath('data.1.name', 'Drinks');
});

it('lists products with variants, prices as money and pagination', function () {
    $tax = TaxRate::factory()->create(['rate' => '5']);
    $product = Product::factory()->create(['name' => ['en' => 'Green Tea', 'bn' => 'সবুজ চা'], 'tax_rate_id' => $tax->id]);
    ProductVariant::factory()->for($product)->create(['sku' => 'TEA-100', 'price' => '450']);
    Product::factory()->withVariants()->count(2)->create();

    $response = api($this->token)->getJson('/api/v1/products?include=variants&per_page=2')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('meta.total', 3)
        ->assertJsonPath('data.0.name', 'Green Tea')
        ->assertJsonPath('data.0.tax_rate', '5.0000')
        ->assertJsonPath('data.0.variants.0.sku', 'TEA-100')
        ->assertJsonPath('data.0.variants.0.name', 'Green Tea')
        ->assertJsonPath('data.0.variants.0.price.amount', '450.00')
        ->assertJsonPath('data.0.variants.0.price.currency', 'BDT');

    expect($response->json('data.0'))->not->toHaveKey('translations')
        ->and($response->json('data.0.variants.0'))->not->toHaveKey('availability');

    api($this->token)->getJson('/api/v1/products?locale=bn')->assertJsonPath('data.0.name', 'সবুজ চা');
});

it('converts prices into the requested currency', function () {
    // 1 USD = 120 BDT.
    ExchangeRate::factory()->create(['currency' => 'USD', 'rate' => '120']);
    $product = Product::factory()->create();
    ProductVariant::factory()->for($product)->create(['price' => '600']);

    api($this->token)->getJson("/api/v1/products/{$product->id}?currency=usd")
        ->assertOk()
        ->assertJsonPath('data.variants.0.price', ['amount' => '5.00', 'currency' => 'USD', 'formatted' => '$5.00']);

    api($this->token)->getJson("/api/v1/products/{$product->id}?currency=EUR")
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'missing_exchange_rate');

    api($this->token)->getJson("/api/v1/products/{$product->id}?currency=XYZ")
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'validation_failed')
        ->assertJsonStructure(['error' => ['fields' => ['currency']]]);
});

it('filters products by search, sku, category and changes since a time', function () {
    $tea = Product::factory()->create(['name' => ['en' => 'Green Tea']]);
    ProductVariant::factory()->for($tea)->create(['sku' => 'TEA-100']);
    $coffee = Product::factory()->create(['name' => ['en' => 'Coffee'], 'category_id' => Category::factory()->create()->id]);
    $coffeeVariant = ProductVariant::factory()->for($coffee)->create(['sku' => 'COF-1', 'barcode' => '8901234567893']);

    $ids = fn (string $query): array => array_column(api($this->token)->getJson('/api/v1/products?'.$query)->assertOk()->json('data'), 'id');

    expect($ids('filter[search]=green'))->toBe([$tea->id])
        ->and($ids('filter[search]=8901234567893'))->toBe([$coffee->id])
        ->and($ids('filter[sku]=TEA-100,COF-1'))->toBe([$tea->id, $coffee->id])
        ->and($ids('filter[category]='.$coffee->category_id))->toBe([$coffee->id]);

    $this->travel(1)->hour();
    $since = now()->toIso8601String();
    $this->travel(1)->minute();
    $coffeeVariant->update(['price' => '99']);

    expect($ids('filter[updated_since]='.urlencode($since)))->toBe([$coffee->id]);

    api($this->token)->getJson('/api/v1/products?filter[colour]=red')->assertStatus(400)->assertJsonPath('error.code', 'invalid_query');
    api($this->token)->getJson('/api/v1/products?per_page=500')->assertUnprocessable();
});

it('includes sellable stock per warehouse, without expired lots or inactive warehouses', function () {
    $closed = Warehouse::factory()->create(['code' => 'OLD', 'is_active' => true]);
    $shop = Warehouse::factory()->create(['code' => 'SHOP']);
    $variant = stockItem(TrackingMode::Batch);
    $fresh = Batch::factory()->for($variant, 'variant')->create();
    $expired = Batch::factory()->for($variant, 'variant')->expiresOn(now()->subDay()->toDateString())->create();

    receiveStock($variant, $this->main, '10', $fresh);
    receiveStock($variant, $this->main, '4', $expired);
    receiveStock($variant, $shop, '3', $fresh);
    receiveStock($variant, $closed, '7', $fresh);
    $closed->update(['is_active' => false]);

    $untracked = ProductVariant::factory()->for(Product::factory()->state(['track_stock' => false]))->create();

    $response = api($this->token)->getJson('/api/v1/products?include=availability')->assertOk();
    $byVariant = collect($response->json('data'))->flatMap(fn (array $product) => $product['variants'])->keyBy('id');

    expect($byVariant[$variant->id]['availability']['total'])->toBe('13.000')
        ->and(collect($byVariant[$variant->id]['availability']['warehouses'])->pluck('available', 'code')->all())
        ->toBe(['MAIN' => '10.000', 'SHOP' => '3.000'])
        ->and($byVariant[$untracked->id]['availability'])->toBeNull();
});

it('shows one variant’s availability', function () {
    $variant = stockItem();
    receiveStock($variant, $this->main, '5');

    api($this->token)->getJson("/api/v1/variants/{$variant->id}/availability")
        ->assertOk()
        ->assertJsonPath('data.sku', $variant->sku)
        ->assertJsonPath('data.availability.total', '5.000')
        ->assertJsonPath('data.availability.warehouses.0.code', 'MAIN');
});

it('checks a cart against the default warehouse', function () {
    $tea = stockItem(variant: ['sku' => 'TEA-100']);
    $coffee = stockItem(variant: ['sku' => 'COF-1']);
    $gone = stockItem(variant: ['sku' => 'OLD-1', 'is_active' => false]);
    receiveStock($tea, $this->main, '5');
    receiveStock($coffee, $this->main, '1');

    api($this->token)->postJson('/api/v1/stock/check', ['items' => [
        ['sku' => 'tea-100', 'quantity' => 2],
        ['variant_id' => $coffee->id, 'quantity' => '1.5'],
        ['variant_id' => $gone->id, 'quantity' => 1],
        ['sku' => 'NOPE', 'quantity' => 1],
    ]])
        ->assertOk()
        ->assertJsonPath('data.ok', false)
        ->assertJsonPath('data.warehouse.code', 'MAIN')
        ->assertJsonPath('data.items.0', ['variant_id' => $tea->id, 'sku' => 'TEA-100', 'requested' => '2.000', 'available' => '5.000', 'ok' => true, 'reason' => null])
        ->assertJsonPath('data.items.1.reason', 'insufficient')
        ->assertJsonPath('data.items.2.reason', 'not_sellable')
        ->assertJsonPath('data.items.3', ['variant_id' => null, 'sku' => 'NOPE', 'requested' => '1.000', 'available' => null, 'ok' => false, 'reason' => 'not_found']);

    api($this->token)->postJson('/api/v1/stock/check', ['items' => [['sku' => 'TEA-100', 'quantity' => 5]]])
        ->assertJsonPath('data.ok', true);

    api($this->token)->postJson('/api/v1/stock/check', ['items' => [['quantity' => 0]]])
        ->assertUnprocessable()
        ->assertJsonStructure(['error' => ['fields' => ['items.0.quantity', 'items.0.sku']]]);
});

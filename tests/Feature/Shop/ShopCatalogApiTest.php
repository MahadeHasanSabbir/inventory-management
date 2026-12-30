<?php

use App\Enums\ApiAbility;
use App\Jobs\MakeImageSizes;
use App\Models\Category;
use App\Models\Company;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\TaxRate;
use App\Models\Warehouse;
use App\Models\WebhookEndpoint;
use App\Rules\ValidBarcode;
use Database\Seeders\ShopDemoSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

beforeEach(function () {
    Storage::fake('public');
});

it('answers exactly like the fixtures of the contract', function () {
    (new ShopDemoSeeder)->run();
    $token = apiToken(Company::query()->where('name', ShopDemoSeeder::COMPANY)->sole(), [ApiAbility::ShopRead->value]);

    foreach (['en', 'bn'] as $locale) {
        $fixture = fn (string $name): array => shopFixture($name, $locale);
        $get = fn (string $path): array => api($token)->getJson("/api/v1/shop/{$path}".(str_contains($path, '?') ? '&' : '?')."locale={$locale}")->assertOk()->json();

        expect(comparable($get('categories')['data']))->toEqual(comparable($fixture('categories')['data']))
            ->and(comparable($get('products')['data']))->toEqual(comparable($fixture('products')['data']))
            ->and(comparable($get('filters')['data']))->toEqual(comparable($fixture('filters')['data']))
            ->and(comparable($get('filters?category=fashion')['data']))->toEqual(comparable($fixture('filters-fashion')['data']))
            ->and($get('products')['meta'])->toMatchArray($fixture('products')['meta'])
            ->and($get('products')['links'])->toHaveKeys(array_keys($fixture('products')['links']));

        foreach ($fixture('products')['data'] as $card) {
            expect(comparable($get('products/'.$card['slug'])['data']))->toEqual(comparable($fixture('products/'.$card['slug'])['data']));
        }
    }
});

it('can seed the demo shop again without changing it', function () {
    Queue::fake([MakeImageSizes::class]);
    (new ShopDemoSeeder)->run();
    $count = fn (): array => array_map(fn (string $table): int => DB::table($table)->count(), ['companies', 'users', 'products', 'product_variants', 'categories', 'stock_movements', 'personal_access_tokens']);
    $before = $count();

    (new ShopDemoSeeder)->run();

    expect($count())->toBe($before);
});

it('gives the demo shop a webhook only where local ones are allowed', function () {
    Queue::fake([MakeImageSizes::class]);
    (new ShopDemoSeeder)->run();
    expect(WebhookEndpoint::withoutCompanyScope()->count())->toBe(0);

    config(['webhooks.allow_http' => true, 'webhooks.allow_private_hosts' => true]);
    (new ShopDemoSeeder)->run();
    (new ShopDemoSeeder)->run();
    expect(WebhookEndpoint::withoutCompanyScope()->count())->toBe(1);
});

it('has only valid barcodes in the demo shop', function () {
    Queue::fake([MakeImageSizes::class]);
    (new ShopDemoSeeder)->run();
    $barcodes = ProductVariant::withoutCompanyScope()->whereNotNull('barcode')->pluck('barcode');

    expect($barcodes)->not->toBeEmpty();
    foreach ($barcodes as $barcode) {
        expect(Validator::make(['barcode' => $barcode], ['barcode' => [new ValidBarcode]])->passes())->toBeTrue($barcode);
    }
});

it('needs the shop:read ability', function () {
    $company = shopCompany();
    $other = apiToken($company, [ApiAbility::CatalogRead->value]);

    foreach (['categories', 'products', 'filters', 'products/x'] as $path) {
        api($other)->getJson("/api/v1/shop/{$path}")->assertForbidden();
    }

    test()->flushHeaders();
    app('auth')->forgetGuards();
    test()->getJson('/api/v1/shop/products')->assertUnauthorized();
});

it('shows only active products marked for the shop with a variant on sale', function () {
    shopCompany();
    $category = Category::factory()->create();
    shopProduct('Shown', ['category_id' => $category->id]);
    shopProduct('Offline', ['is_online' => false, 'category_id' => $category->id]);
    shopProduct('Inactive', ['is_active' => false]);
    shopProduct('No variant', [], ['is_active' => false]);
    shopProduct('Deleted')->delete();

    expect(shopSlugs())->toBe(['shown']);

    foreach (['offline', 'inactive', 'no-variant', 'deleted'] as $slug) {
        api(test()->token)->getJson("/api/v1/shop/products/{$slug}")->assertNotFound()->assertJsonPath('error.code', 'not_found');
    }

    api(test()->token)->getJson('/api/v1/shop/categories')->assertJsonPath('data.0.product_count', 1);
});

it('never shows another company\'s catalog', function () {
    asCompany(Company::factory()->create(), function () {
        $category = Category::factory()->create(['slug' => 'theirs']);
        shopProduct('Their product', ['category_id' => $category->id]);
    });
    shopCompany();
    shopProduct('Ours');

    expect(shopSlugs())->toBe(['ours']);
    api(test()->token)->getJson('/api/v1/shop/products/their-product')->assertNotFound();
    api(test()->token)->getJson('/api/v1/shop/filters?category=theirs')->assertNotFound();
    api(test()->token)->getJson('/api/v1/shop/categories')->assertExactJson(['data' => []]);
});

it('hides categories below an inactive one but keeps their products', function () {
    shopCompany();
    $parent = Category::factory()->create(['is_active' => false]);
    $child = Category::factory()->create(['parent_id' => $parent->id]);
    shopProduct('Tea', ['category_id' => $child->id]);

    api(test()->token)->getJson('/api/v1/shop/categories')->assertExactJson(['data' => []]);
    api(test()->token)->getJson('/api/v1/shop/products/tea')->assertJsonPath('data.category_id', null)->assertJsonPath('data.category_path', []);
});

it('filters and sorts products', function () {
    shopCompany();
    $clothes = Category::factory()->create(['slug' => 'clothes']);
    $shirts = Category::factory()->create(['slug' => 'shirts', 'parent_id' => $clothes->id]);
    $shirt = shopProduct('Shirt', ['category_id' => $shirts->id, 'is_featured' => true], ['price' => '500', 'compare_at_price' => '600', 'options' => ['Size' => 'L', 'Colour "x"' => 'Red']]);
    ProductVariant::factory()->for($shirt)->create(['price' => '900', 'options' => ['Size' => 'XL']]);
    $mug = shopProduct('Mug', [], ['price' => '250', 'sku' => 'MUG-77']);
    shopProduct('Apron', ['category_id' => $clothes->id], ['price' => '700', 'compare_at_price' => '700']);

    expect(shopSlugs())->toBe(['apron', 'mug', 'shirt'])
        ->and(shopSlugs('?sort=price'))->toBe(['mug', 'shirt', 'apron'])
        ->and(shopSlugs('?sort=-price'))->toBe(['apron', 'shirt', 'mug'])
        ->and(shopSlugs('?sort=name'))->toBe(['apron', 'mug', 'shirt'])
        ->and(shopSlugs('?filter[category]=clothes'))->toBe(['apron', 'shirt'])
        ->and(shopSlugs('?filter[category]=shirts'))->toBe(['shirt'])
        ->and(shopSlugs('?filter[category]=unknown'))->toBe([])
        ->and(shopSlugs('?filter[featured]=1'))->toBe(['shirt'])
        ->and(shopSlugs('?filter[on_sale]=1'))->toBe(['shirt'])
        ->and(shopSlugs('?filter[search]=mug-77'))->toBe(['mug'])
        ->and(shopSlugs('?filter[ids]='.$mug->id.','.$shirt->id))->toBe(['mug', 'shirt'])
        ->and(shopSlugs('?filter[price_min]=600&filter[price_max]=800'))->toBe(['apron'])
        ->and(shopSlugs('?filter[option][Size]=L,M'))->toBe(['shirt'])
        ->and(shopSlugs('?'.http_build_query(['filter' => ['option' => ['Colour "x"' => 'Red']]])))->toBe(['shirt'])
        // Size XL costs 900, so no single variant matches both.
        ->and(shopSlugs('?filter[option][Size]=XL&filter[price_max]=500'))->toBe([])
        ->and(shopSlugs('?'.http_build_query(['filter' => ['option' => ["Size') OR 1=1 -- " => 'L']]])))->toBe([])
        ->and(shopSlugs('?per_page=2&page=2'))->toBe(['shirt']);
});

it('refuses invalid filters', function (string $query, string $field) {
    shopCompany();

    api(test()->token)->getJson("/api/v1/shop/products?{$query}")
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'validation_failed')
        ->assertJsonStructure(['error' => ['fields' => [$field]]]);
})->with([
    ['sort=cost', 'sort'],
    ['per_page=101', 'per_page'],
    ['filter[brand]=1;2', 'filter.brand'],
    ['filter[price_min]=abc', 'filter.price_min'],
]);

it('finds products changed since a moment, also by their variants', function () {
    shopCompany();
    $this->travelTo('2026-01-01 00:00:00');
    shopProduct('Old');
    $variant = shopProduct('Repriced')->variants()->sole();
    $this->travelTo('2026-02-01 00:00:00');
    $variant->update(['price' => '120']);

    expect(shopSlugs('?filter[updated_since]=2026-01-15T00:00:00Z'))->toBe(['repriced']);
});

it('includes tax in every price, rounding half up', function () {
    shopCompany();
    $tax = TaxRate::factory()->create(['rate' => '7.5']);
    shopProduct('Taxed', ['tax_rate_id' => $tax->id], ['price' => '99.80', 'compare_at_price' => '150']);

    // 99.80 + 7.485
    api(test()->token)->getJson('/api/v1/shop/products/taxed')
        ->assertJsonPath('data.price_from.amount', '107.29')
        ->assertJsonPath('data.variants.0.compare_at_price.amount', '161.25');
    expect(shopSlugs('?filter[price_min]=107.29&filter[price_max]=107.29'))->toBe(['taxed'])
        ->and(shopSlugs('?filter[price_max]=107.28'))->toBe([]);
    api(test()->token)->getJson('/api/v1/shop/filters')->assertJsonPath('data.price.min.amount', '107.29');
});

it('tells what can be sold from the shop\'s warehouse', function () {
    shopCompany();
    $warehouse = Warehouse::ensureDefaultFor($this->company);
    $stocked = stockItem(variant: ['price' => '10']);
    $elsewhere = stockItem(variant: ['price' => '10']);
    Product::query()->update(['is_online' => true, 'track_stock' => true]);
    receiveStock($stocked, $warehouse, '250');
    receiveStock($elsewhere, Warehouse::factory()->create(), '5');

    api(test()->token)->getJson('/api/v1/shop/products/'.$stocked->product->slug)
        ->assertJsonPath('data.in_stock', true)
        ->assertJsonPath('data.variants.0.available', '250.000')
        ->assertJsonPath('data.variants.0.max_quantity', '100.000');
    api(test()->token)->getJson('/api/v1/shop/products/'.$elsewhere->product->slug)
        ->assertJsonPath('data.in_stock', false)
        ->assertJsonPath('data.variants.0.available', '0.000');
    expect(shopSlugs('?filter[in_stock]=1'))->toBe([$stocked->product->slug]);
});

it('sends an old address on to the new one', function () {
    shopCompany();
    $product = shopProduct('Green tea');
    $product->update(['slug' => 'organic-green-tea']);

    api(test()->token)->getJson('/api/v1/shop/products/green-tea')
        ->assertNotFound()
        ->assertJsonPath('error.code', 'moved')
        ->assertJsonPath('error.slug', 'organic-green-tea');

    $product->update(['is_online' => false]);
    api(test()->token)->getJson('/api/v1/shop/products/green-tea')->assertJsonPath('error.code', 'not_found');
});

it('adds the details of each product to a list when asked', function () {
    Queue::fake([MakeImageSizes::class]);
    (new ShopDemoSeeder)->run();
    $token = apiToken(Company::query()->where('name', ShopDemoSeeder::COMPANY)->sole(), [ApiAbility::ShopRead->value]);
    $list = api($token)->getJson('/api/v1/shop/products?include=details&per_page=100')->assertOk()->json('data');

    expect($list)->toHaveCount(count(shopFixture('products')['data']));

    foreach ($list as $product) {
        $page = api($token)->getJson('/api/v1/shop/products/'.$product['slug'])->json('data');
        expect($product)->toHaveKeys(['description', 'images', 'variants', 'category_path'])
            ->and(array_intersect_key($page, $product))->toEqual($product);
    }

    api($token)->getJson('/api/v1/shop/products?include=costs')->assertUnprocessable();
});

it('reads a page of products with a fixed number of queries', function (string $query) {
    shopCompany();
    // The token's last use is saved once a second.
    $this->freezeTime();
    $count = function () use ($query): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        shopSlugs($query);

        return count(DB::getQueryLog());
    };
    shopProduct('One');
    $count();
    $one = $count();
    foreach (range(1, 6) as $i) {
        shopProduct("More {$i}");
    }

    expect($count())->toBe($one);
})->with(['', '?include=details']);

it('refuses odd filters instead of failing', function (string $path) {
    $token = apiToken(shopCompany(), [ApiAbility::ShopRead->value]);

    api($token)->getJson('/api/v1/shop/'.$path)->assertUnprocessable()->assertJsonPath('error.code', 'validation_failed');
})->with([
    'products?filter[option][%FF]=x',
    'products?filter[price_min]=1.234',
    'filters?category[]=x',
]);

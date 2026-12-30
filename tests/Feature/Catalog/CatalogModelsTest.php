<?php

use App\Models\Category;
use App\Models\Company;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Unit;
use Illuminate\Database\UniqueConstraintViolationException;

beforeEach(function () {
    $this->company = Company::factory()->create();
    useCompany($this->company);
});

it('stores names per language and falls back to English', function () {
    $product = Product::factory()->create(['name' => ['en' => 'Rice', 'bn' => 'চাল']]);

    app()->setLocale('bn');
    expect($product->name)->toBe('চাল');

    $plain = Product::factory()->create(['name' => ['en' => 'Salt', 'bn' => '']]);
    expect($plain->fresh()->name)->toBe('Salt')
        ->and($plain->fresh()->getTranslations('name'))->toBe(['en' => 'Salt']);
});

it('searches translated names in any language, ignoring case', function () {
    Product::factory()->create(['name' => ['en' => 'Basmati Rice', 'bn' => 'বাসমতি চাল']]);
    Product::factory()->create(['name' => ['en' => 'Sugar']]);

    expect(Product::query()->whereTranslationLike('name', 'basmati')->count())->toBe(1)
        ->and(Product::query()->whereTranslationLike('name', 'চাল')->count())->toBe(1)
        ->and(Product::query()->whereTranslationLike('name', '%')->count())->toBe(0);
});

it('creates unique slugs per company', function () {
    $first = Category::factory()->create(['name' => ['en' => 'Drinks']]);
    $second = Category::factory()->create(['name' => ['en' => 'Drinks']]);

    useCompany(Company::factory()->create());
    $elsewhere = Category::factory()->create(['name' => ['en' => 'Drinks']]);

    expect($first->slug)->toBe('drinks')
        ->and($second->slug)->not->toBe('drinks')->toStartWith('drinks-')
        ->and($elsewhere->slug)->toBe('drinks');
});

it('lists categories as paths in tree order', function () {
    $food = Category::factory()->create(['name' => ['en' => 'Food'], 'position' => 1]);
    $drinks = Category::factory()->childOf($food)->create(['name' => ['en' => 'Drinks']]);
    $tea = Category::factory()->childOf($drinks)->create(['name' => ['en' => 'Tea']]);
    $tools = Category::factory()->create(['name' => ['en' => 'Tools'], 'position' => 2]);

    expect(Category::options())->toBe([
        $food->id => 'Food',
        $drinks->id => 'Food › Drinks',
        $tea->id => 'Food › Drinks › Tea',
        $tools->id => 'Tools',
    ])->and(array_keys(Category::options(except: $drinks)))->toBe([$food->id, $tools->id]);
});

it('refuses to put a category inside its own subtree', function () {
    $parent = Category::factory()->create();
    $child = Category::factory()->childOf($parent)->create();

    $parent->update(['parent_id' => $child->id]);
})->throws(InvalidArgumentException::class);

it('allows the same SKU in different companies but not twice in one', function () {
    ProductVariant::factory()->create(['sku' => 'TEA-1']);

    useCompany(Company::factory()->create());
    expect(ProductVariant::factory()->create(['sku' => 'TEA-1'])->exists)->toBeTrue();

    useCompany($this->company);
    ProductVariant::factory()->create(['sku' => 'TEA-1']);
})->throws(UniqueConstraintViolationException::class);

it('soft-deletes variants with their product', function () {
    $product = Product::factory()->withVariants(2)->create();

    $product->delete();

    expect(ProductVariant::query()->count())->toBe(0)
        ->and(ProductVariant::withTrashed()->count())->toBe(2);
});

it('labels variants with their options', function () {
    $product = Product::factory()->create(['name' => ['en' => 'T-shirt']]);
    $variant = ProductVariant::factory()->for($product)->create(['options' => ['Color' => 'Red', 'Size' => 'L']]);
    $simple = ProductVariant::factory()->for($product)->create(['options' => []]);

    expect($variant->displayName())->toBe('T-shirt · Red / L')
        ->and($simple->fresh()->options)->toBeNull()
        ->and($simple->displayName())->toBe('T-shirt');
});

it('keeps catalog data inside its company', function () {
    Unit::factory()->create();
    Product::factory()->withVariants()->create();

    useCompany(Company::factory()->create());

    expect(Unit::query()->count())->toBe(0)
        ->and(Product::query()->count())->toBe(0)
        ->and(ProductVariant::query()->count())->toBe(0);
});

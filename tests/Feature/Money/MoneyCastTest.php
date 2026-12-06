<?php

use App\Models\Company;
use App\Models\ProductVariant;
use Brick\Math\Exception\RoundingNecessaryException;
use Brick\Money\Money;

beforeEach(function () {
    useCompany(Company::factory()->create(['base_currency' => 'BDT']));
});

it('stores minor units and reads Money in the base currency', function () {
    $variant = ProductVariant::factory()->create(['price' => '1250.50']);

    expect($variant->getRawOriginal('price'))->toBe(125050)
        ->and($variant->fresh()->price)->toEqual(Money::of('1250.50', 'BDT'));
});

it('accepts Money in the same currency', function () {
    $variant = ProductVariant::factory()->create(['price' => Money::of(99, 'BDT')]);

    expect($variant->fresh()->price->getMinorAmount()->toInt())->toBe(9900);
});

it('refuses Money in another currency', function () {
    ProductVariant::factory()->make(['price' => Money::of(10, 'USD')]);
})->throws(InvalidArgumentException::class);

it('refuses amounts finer than the currency allows instead of rounding', function () {
    ProductVariant::factory()->make(['price' => '10.005']);
})->throws(RoundingNecessaryException::class);

it('uses currencies without minor units', function () {
    useCompany(Company::factory()->create(['country' => 'JP', 'base_currency' => 'JPY']));

    $variant = ProductVariant::factory()->create(['price' => '1500']);

    expect($variant->getRawOriginal('price'))->toBe(1500)
        ->and($variant->fresh()->price->getCurrency()->getCurrencyCode())->toBe('JPY');
});

it('serialises as a major-unit string for forms and arrays', function () {
    $variant = ProductVariant::factory()->create(['price' => '12.5']);

    expect($variant->fresh()->toArray()['price'])->toBe('12.50');
});

it('reads the base currency of the record\'s own company', function () {
    $variant = ProductVariant::factory()->create(['price' => '5']);

    // Another company is current; the variant still reads in its own currency (platform code).
    useCompany(Company::factory()->create(['base_currency' => 'USD']));
    $loaded = ProductVariant::withoutCompanyScope()->findOrFail($variant->id);

    expect($loaded->price->getCurrency()->getCurrencyCode())->toBe('BDT');
});

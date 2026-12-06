<?php

use App\Models\Company;
use App\Models\ProductVariant;
use App\Rules\ValidBarcode;
use App\Support\Barcodes\BarcodeRenderer;
use App\Support\Barcodes\Gtin;
use App\Support\Barcodes\InternalBarcode;
use Illuminate\Support\Facades\Validator;

it('checks GTIN check digits', function (string $code, bool $valid) {
    expect(Gtin::isValid($code))->toBe($valid);
})->with([
    'EAN-13' => ['4006381333931', true],
    'EAN-13 typo' => ['4006381333932', false],
    'UPC-A' => ['036000291452', true],
    'EAN-8' => ['96385074', true],
    'GTIN-14' => ['10614141000415', true],
    'too short' => ['12345', false],
]);

it('validates barcodes', function (string $code, bool $passes) {
    $validator = Validator::make(['barcode' => $code], ['barcode' => [new ValidBarcode]]);

    expect($validator->passes())->toBe($passes);
})->with([
    'valid EAN-13' => ['4006381333931', true],
    'EAN-13 with a wrong check digit' => ['4006381333932', false],
    'alphanumeric Code 128' => ['ABC-123/X', true],
    'contains a space' => ['ABC 123', false],
    'non-ASCII' => ['বার১২৩', false],
    'odd length digits are not GTINs' => ['12345', true],
]);

it('generates unique in-store EAN-13 codes', function () {
    useCompany(Company::factory()->create());

    $code = InternalBarcode::generate();

    expect($code)->toHaveLength(13)->toStartWith('2')
        ->and(Gtin::isValid($code))->toBeTrue();
});

it('does not reuse a barcode held by a deleted variant', function () {
    useCompany(Company::factory()->create());
    $variant = ProductVariant::factory()->withBarcode()->create();
    $variant->delete();

    expect(ProductVariant::withTrashed()->where('barcode', $variant->barcode)->exists())->toBeTrue();
});

it('renders GTINs in their own symbology and the rest as Code 128', function () {
    expect(BarcodeRenderer::type('4006381333931'))->toBe('EAN13')
        ->and(BarcodeRenderer::type('036000291452'))->toBe('UPCA')
        ->and(BarcodeRenderer::type('SKU-1'))->toBe('C128')
        ->and(BarcodeRenderer::svg('4006381333931'))->toContain('<svg');
});

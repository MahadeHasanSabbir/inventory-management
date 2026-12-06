<?php

use App\Enums\CompanyRole;
use App\Http\Controllers\LabelSheetController;
use App\Models\Company;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Support\Labels\LabelFormat;
use App\Support\Pdf\PdfFactory;

beforeEach(function () {
    [$this->company, $this->user] = companyWithMember(CompanyRole::Cashier, ['base_currency' => 'BDT']);
    useCompany($this->company);
});

it('renders a label PDF inline, including Bangla names', function (LabelFormat $format) {
    $product = Product::factory()->create(['name' => ['en' => 'Rice', 'bn' => 'চিনিগুঁড়া চাল']]);
    $withBarcode = ProductVariant::factory()->for($product)->withBarcode()->create();
    $skuOnly = ProductVariant::factory()->for($product)->create(['sku' => 'RICE-5KG']);

    $url = LabelSheetController::url($this->company, [$withBarcode->id => 3, $skuOnly->id => 1], $format, true);

    $response = $this->actingAs($this->user)->get($url);

    $response->assertOk()
        ->assertHeader('Content-Type', 'application/pdf')
        ->assertHeader('Content-Disposition', 'inline; filename="labels.pdf"');

    expect($response->getContent())->toStartWith('%PDF');
})->with(LabelFormat::cases());

it('does not print labels for another company\'s variants', function () {
    useCompany(Company::factory()->create());
    $foreign = ProductVariant::factory()->create();

    $url = LabelSheetController::url($this->company, [$foreign->id => 1], LabelFormat::A4x24, false);

    $this->actingAs($this->user)->get($url)->assertNotFound();
});

it('needs product access', function () {
    $outsider = User::factory()->create();
    $variant = ProductVariant::factory()->create();

    $url = LabelSheetController::url($this->company, [$variant->id => 1], LabelFormat::A4x24, false);

    $this->actingAs($outsider)->get($url)->assertNotFound();
});

it('limits the number of labels', function () {
    $variant = ProductVariant::factory()->create();

    $url = LabelSheetController::url($this->company, [$variant->id => 501], LabelFormat::A4x24, false);

    $this->actingAs($this->user)->get($url)->assertSessionHasErrors('copies.'.$variant->id);
});

it('sets Bangla text in Hind Siliguri', function () {
    $product = Product::factory()->create(['name' => ['en' => 'Rice', 'bn' => 'চিনিগুঁড়া চাল']]);
    $variant = ProductVariant::factory()->for($product)->create();
    $this->company->forceFill(['default_locale' => 'bn'])->save();

    $pdf = $this->actingAs($this->user)
        ->get(LabelSheetController::url($this->company, [$variant->id => 1], LabelFormat::Roll50x25, true))
        ->getContent();

    expect($pdf)->toContain('HindSiliguri');
});

it('loads the Bangla font files without errors, in regular and bold', function () {
    // mPDF reports some unsupported font tables only as PHP warnings, which the
    // test runner records instead of throwing; treat them as failures here.
    set_error_handler(function (int $level, string $message, string $file, int $line): never {
        throw new ErrorException($message, 0, $level, $file, $line);
    });

    try {
        $mpdf = PdfFactory::make(['tempDir' => storage_path('framework/testing/mpdf-'.uniqid())]);
        $mpdf->WriteHTML('<p>চিনিগুঁড়া চাল ক্ষ্ম স্ত্র ৳</p><p><b>চিনিগুঁড়া চাল ক্ষ্ম স্ত্র ৳</b></p>');

        expect(PdfFactory::output($mpdf))->toStartWith('%PDF');
    } finally {
        restore_error_handler();
    }
});

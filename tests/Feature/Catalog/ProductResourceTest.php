<?php

use App\Enums\CompanyRole;
use App\Enums\TrackingMode;
use App\Filament\App\Resources\Products\Pages\CreateProduct;
use App\Filament\App\Resources\Products\Pages\EditProduct;
use App\Filament\App\Resources\Products\Pages\ListProducts;
use App\Models\Category;
use App\Models\Company;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use Filament\Forms\Components\Repeater;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    [$this->company, $this->user] = companyWithMember(CompanyRole::Manager, ['base_currency' => 'BDT']);
    $this->actingAs($this->user);
    inAppPanel($this->company);
});

it('creates a product with variants and translations', function () {
    $undoRepeaterFake = Repeater::fake();
    $category = Category::factory()->create();

    Livewire::test(CreateProduct::class)
        ->fillForm([
            'name' => ['en' => 'T-shirt', 'bn' => 'টি-শার্ট'],
            'category_id' => $category->id,
            'tracking_mode' => TrackingMode::Serial,
            'variants' => [
                ['sku' => 'TS-RED-L', 'barcode' => '4006381333931', 'price' => '450.00', 'cost' => '300', 'options' => ['Color' => 'Red', 'Size' => 'L'], 'reorder_point' => '5', 'safety_stock' => '2', 'is_active' => true],
                ['sku' => 'TS-BLU-M', 'barcode' => '', 'price' => '450', 'cost' => '300', 'options' => ['Color' => 'Blue', 'Size' => 'M'], 'reorder_point' => '0', 'safety_stock' => '0', 'is_active' => true],
            ],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $undoRepeaterFake();

    $product = Product::query()->sole();
    $red = $product->variants()->where('sku', 'TS-RED-L')->sole();

    expect($product->getTranslations('name'))->toEqual(['en' => 'T-shirt', 'bn' => 'টি-শার্ট'])
        ->and($product->tracking_mode)->toBe(TrackingMode::Serial)
        ->and($product->company_id)->toBe($this->company->id)
        ->and($product->variants)->toHaveCount(2)
        ->and($red->getRawOriginal('price'))->toBe(45000)
        ->and($red->options)->toBe(['Color' => 'Red', 'Size' => 'L'])
        ->and($product->variants()->where('sku', 'TS-BLU-M')->sole()->barcode)->toBeNull();
});

it('rejects a SKU already used in the company, even by a deleted variant', function () {
    $undoRepeaterFake = Repeater::fake();
    ProductVariant::factory()->create(['sku' => 'DUP-1'])->delete();

    Livewire::test(CreateProduct::class)
        ->fillForm([
            'name' => ['en' => 'Copy'],
            'variants' => [['sku' => 'DUP-1', 'price' => '1', 'cost' => '1']],
        ])
        ->call('create')
        ->assertHasFormErrors(['variants.0.sku']);

    $undoRepeaterFake();
});

it('accepts a SKU that only another company uses', function () {
    $undoRepeaterFake = Repeater::fake();
    asCompany(Company::factory()->create(), fn () => ProductVariant::factory()->create(['sku' => 'SHARED-1']));

    Livewire::test(CreateProduct::class)
        ->fillForm([
            'name' => ['en' => 'Mine'],
            'variants' => [['sku' => 'SHARED-1', 'price' => '1', 'cost' => '1']],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $undoRepeaterFake();
});

it('rejects a barcode with a wrong check digit and prices with too many decimals', function () {
    $undoRepeaterFake = Repeater::fake();

    Livewire::test(CreateProduct::class)
        ->fillForm([
            'name' => ['en' => 'Bad'],
            'variants' => [['sku' => 'B-1', 'barcode' => '4006381333932', 'price' => '1.005', 'cost' => '1']],
        ])
        ->call('create')
        ->assertHasFormErrors(['variants.0.barcode', 'variants.0.price']);

    $undoRepeaterFake();
});

it('requires the English name', function () {
    Livewire::test(CreateProduct::class)
        ->fillForm(['name' => ['en' => '', 'bn' => 'শুধু বাংলা']])
        ->call('create')
        ->assertHasFormErrors(['name.en' => 'required']);
});

it('edits a product and keeps existing translations visible', function () {
    $product = Product::factory()->withVariants()->create(['name' => ['en' => 'Tea', 'bn' => 'চা']]);

    Livewire::test(EditProduct::class, ['record' => $product->getRouteKey()])
        ->assertSchemaStateSet(['name.en' => 'Tea', 'name.bn' => 'চা'])
        ->fillForm(['name' => ['en' => 'Green tea', 'bn' => 'সবুজ চা']])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($product->fresh()->getTranslations('name'))->toEqual(['en' => 'Green tea', 'bn' => 'সবুজ চা']);
});

it('finds products by name, SKU or scanned barcode', function () {
    $tea = Product::factory()->has(ProductVariant::factory()->state(['sku' => 'TEA-100', 'barcode' => '4006381333931']), 'variants')
        ->create(['name' => ['en' => 'Tea', 'bn' => 'চা']]);
    $salt = Product::factory()->withVariants()->create(['name' => ['en' => 'Salt']]);

    Livewire::test(ListProducts::class)
        ->searchTable('4006381333931')->assertCanSeeTableRecords([$tea])->assertCanNotSeeTableRecords([$salt])
        ->searchTable('tea-1')->assertCanSeeTableRecords([$tea])->assertCanNotSeeTableRecords([$salt])
        ->searchTable('চা')->assertCanSeeTableRecords([$tea])->assertCanNotSeeTableRecords([$salt]);
});

it('does not show or open another company\'s products', function () {
    $foreign = asCompany(Company::factory()->create(), fn () => Product::factory()->withVariants()->create());

    Livewire::test(ListProducts::class)->assertCanNotSeeTableRecords([$foreign]);

    $this->get("/app/{$this->company->slug}/products/{$foreign->id}/edit")->assertNotFound();
});

it('lets a cashier see products but not create, edit or delete them', function () {
    $cashier = User::factory()->create();
    $this->company->addMember($cashier, CompanyRole::Cashier);
    $product = Product::factory()->withVariants()->create();
    $this->actingAs($cashier);

    $this->get("/app/{$this->company->slug}/products")->assertOk();
    $this->get("/app/{$this->company->slug}/products/create")->assertForbidden();
    $this->get("/app/{$this->company->slug}/products/{$product->id}/edit")->assertForbidden();
});

it('accepts photos but not SVG files as the product image', function () {
    Storage::fake(Product::IMAGE_DISK);
    $product = stockItem()->product;
    $svg = '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>';

    Livewire::test(EditProduct::class, ['record' => $product->getKey()])
        ->fillForm(['image_path' => UploadedFile::fake()->createWithContent('logo.svg', $svg)->mimeType('image/svg+xml')])
        ->call('save')
        ->assertHasFormErrors(['image_path']);
    expect($product->fresh()->image_path)->toBeNull();

    Livewire::test(EditProduct::class, ['record' => $product->getKey()])
        ->fillForm(['image_path' => UploadedFile::fake()->image('photo.png')])
        ->call('save')
        ->assertHasNoFormErrors();
    $path = $product->fresh()->image_path;
    expect($path)->toStartWith(Product::imageDirectory($this->company->id));
    Storage::disk(Product::IMAGE_DISK)->assertExists($path);

    // Saving again keeps the picture.
    Livewire::test(EditProduct::class, ['record' => $product->getKey()])->call('save')->assertHasNoFormErrors();
    expect($product->fresh()->image_path)->toBe($path);
});

it('refuses an image path sent by the browser', function () {
    Storage::fake(Product::IMAGE_DISK);
    $product = stockItem()->product;
    $foreign = Product::imageDirectory(Company::factory()->create()->id).'/theirs.png';
    Storage::disk(Product::IMAGE_DISK)->put($foreign, 'x');

    Livewire::test(EditProduct::class, ['record' => $product->getKey()])
        ->set('data.image_path', ['x' => $foreign])
        ->call('save')
        ->assertHasFormErrors(['image_path']);

    expect($product->fresh()->image_path)->toBeNull();
    Storage::disk(Product::IMAGE_DISK)->assertExists($foreign);
});

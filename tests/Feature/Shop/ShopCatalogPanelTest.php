<?php

use App\Enums\CompanyRole;
use App\Enums\ShopLayout;
use App\Filament\App\Resources\Products\Pages\CreateProduct;
use App\Filament\App\Resources\Products\Pages\EditProduct;
use App\Filament\App\Resources\Products\Pages\ListProducts;
use App\Jobs\MakeImageSizes;
use App\Models\Category;
use App\Models\ImageRendition;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\Shop\ShopCategories;
use App\Support\Images\PhotoDetails;
use App\Support\Images\ResponsiveImages;
use Filament\Forms\Components\Repeater;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    Storage::fake('public');
    [$this->company, $this->user] = companyWithMember(CompanyRole::Manager, ['base_currency' => 'BDT']);
    onPlan($this->company, 'business');
    $this->actingAs($this->user);
    inAppPanel($this->company);
});

it('saves what the online shop shows', function () {
    $undoRepeaterFake = Repeater::fake();

    Livewire::test(CreateProduct::class)
        ->fillForm([
            'name' => ['en' => 'Green tea'],
            'variants' => [['sku' => 'GT-1', 'price' => '100', 'cost' => '60', 'compare_at_price' => '120', 'is_active' => true]],
            'is_online' => true,
            'is_featured' => true,
            'gallery' => [UploadedFile::fake()->image('side.jpg', 900, 600)],
            'specifications' => [['name' => ['en' => 'Weight', 'bn' => 'ওজন'], 'value' => ['en' => '200 g', 'bn' => '২০০ গ্রাম']]],
            'meta_title' => ['en' => 'Buy green tea'],
        ])
        ->call('create')
        ->assertHasNoFormErrors();
    $undoRepeaterFake();

    $product = Product::query()->sole();

    expect($product->slug)->toBe('green-tea')
        ->and($product->is_online)->toBeTrue()
        ->and($product->is_featured)->toBeTrue()
        ->and($product->gallery)->toHaveCount(1)
        ->and($product->specifications[0]['value']['bn'])->toBe('২০০ গ্রাম')
        ->and($product->meta_title)->toBe('Buy green tea')
        ->and((string) $product->variants()->sole()->compare_at_price->getAmount())->toBe('120.00')
        ->and(ImageRendition::query()->sole()->widths)->toBe([400, 800, 900]);
});

it('leaves the offer price empty when none is given', function () {
    $undoRepeaterFake = Repeater::fake();

    Livewire::test(CreateProduct::class)
        ->fillForm(['name' => ['en' => 'Mug'], 'variants' => [['sku' => 'M-1', 'price' => '100', 'cost' => '60', 'is_active' => true]]])
        ->call('create')
        ->assertHasNoFormErrors();
    $undoRepeaterFake();

    expect(ProductVariant::query()->sole()->compare_at_price)->toBeNull();
});

it('refuses the address of another product, even a deleted one', function () {
    Product::factory()->create(['slug' => 'taken'])->delete();
    $product = ProductVariant::factory()->create()->product;

    Livewire::test(EditProduct::class, ['record' => $product->getRouteKey()])
        ->fillForm(['slug' => 'taken'])
        ->call('save')
        ->assertHasFormErrors(['slug']);
});

it('puts products in the shop and takes them out in bulk', function () {
    $products = Product::factory()->count(2)->create();

    Livewire::test(ListProducts::class)->callTableBulkAction('showOnline', $products);
    expect(Product::query()->where('is_online', true)->count())->toBe(2);

    Livewire::test(ListProducts::class)->callTableBulkAction('hideOnline', $products->take(1));
    expect(Product::query()->where('is_online', true)->count())->toBe(1);
});

it('hides the shop settings on a plan without the API', function () {
    onPlan($this->company, 'starter');

    Livewire::test(CreateProduct::class)->assertFormFieldHidden('is_online');
    Livewire::test(ListProducts::class)->assertTableBulkActionHidden('showOnline');
});

it('makes smaller copies and deletes them with the picture', function () {
    $disk = Storage::disk('public');
    $disk->put('a/photo.jpg', UploadedFile::fake()->image('photo.jpg', 1600, 800)->getContent());
    $product = Product::factory()->create(['image_path' => 'a/photo.jpg']);

    $disk->assertExists(['a/photo-400.webp', 'a/photo-800.webp', 'a/photo-1200.webp']);
    expect(getimagesizefromstring($disk->get('a/photo-400.webp')))->toMatchArray([0 => 400, 1 => 200])
        ->and(app(ResponsiveImages::class)->data('a/photo.jpg', 'Photo')['url'])->toEndWith('a/photo-800.webp');

    $product->update(['image_path' => null]);

    expect($disk->allFiles())->toBe([])->and(ImageRendition::query()->count())->toBe(0);
});

it('keeps the original of a file it cannot read', function () {
    Storage::disk('public')->put('a/broken.jpg', 'not a picture');
    MakeImageSizes::dispatchSync($this->company->id, 'a/broken.jpg');

    expect(app(ResponsiveImages::class)->data('a/broken.jpg', 'x'))->toMatchArray(['srcset' => null])
        ->and(ImageRendition::query()->count())->toBe(0);
});

it('gives a category the look of its parent unless it has its own', function () {
    $catalog = app(ShopCategories::class);
    $parent = Category::factory()->create(['shop_layout' => ShopLayout::Gallery]);
    $child = Category::factory()->create(['parent_id' => $parent->id]);
    $own = Category::factory()->create(['parent_id' => $parent->id, 'shop_layout' => ShopLayout::Compact]);

    expect($catalog->layout($child))->toBe(ShopLayout::Gallery)
        ->and($catalog->layout($own))->toBe(ShopLayout::Compact);
});

it('takes out what a phone notes in a photo, but not how to turn it', function () {
    $image = imagecreatetruecolor(600, 300);
    imagefilledrectangle($image, 0, 0, 299, 299, 0xFF0000);
    ob_start();
    imagejpeg($image, null, 100);
    $plain = (string) ob_get_clean();
    $segment = fn (int $marker, string $data): string => "\xFF".chr($marker).pack('n', strlen($data) + 2).$data;
    // Orientation 6 (turn right) and, as a phone adds: a place, a comment, other photos after the end.
    $exif = "Exif\0\0II*\0".pack('VvvvVvvV', 8, 1, 0x0112, 3, 1, 6, 0, 0).'GPS 23.8103 90.4125';
    $photo = "\xFF\xD8".$segment(0xE1, $exif).$segment(0xE1, 'http://ns.adobe.com/xap/1.0/ GPS').$segment(0xE2, "MPF\0GPS").$segment(0xFE, 'GPS')
        .$segment(0xE2, "ICC_PROFILE\0kept").substr($plain, 2).'GPS'.$plain;
    Storage::disk('public')->put('photo.jpg', $photo);

    app(ResponsiveImages::class)->make('photo.jpg');

    $clean = Storage::disk('public')->get('photo.jpg');
    expect($clean)->not->toContain('GPS')->toContain('ICC_PROFILE')
        ->and(PhotoDetails::orientationOf($clean))->toBe(6)
        ->and(PhotoDetails::strip($clean))->toBe($clean)
        // The picture itself is the same, to the byte.
        ->and(str_ends_with($clean, substr($plain, (int) strpos($plain, "\xFF\xDB"))))->toBeTrue()
        ->and(array_slice(getimagesizefromstring(Storage::disk('public')->get('photo-300.webp')), 0, 2))->toBe([300, 600]);

    foreach (['', 'text', "\xFF\xD8", "\xFF\xD8\xFF\xE1\xFF\xFFcut off", substr($plain, 0, 2000)] as $broken) {
        expect(PhotoDetails::strip($broken))->toBe($broken);
    }
});

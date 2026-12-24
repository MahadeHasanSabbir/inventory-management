<?php

namespace App\Models;

use App\Billing\PlanLimits;
use App\Enums\TrackingMode;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasCompanySlug;
use App\Models\Concerns\HasImages;
use App\Models\Concerns\RecordsActivity;
use App\Models\Concerns\Translatable;
use App\Support\Images\ResponsiveImages;
use App\Support\Tenancy\CurrentCompany;
use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A sellable item. Stock, prices and barcodes live on its variants; a simple
 * product has exactly one variant without options.
 *
 * @property int $id
 * @property int $company_id
 * @property int|null $category_id
 * @property int|null $brand_id
 * @property int|null $unit_id
 * @property int|null $tax_rate_id
 * @property string $name
 * @property string|null $description
 * @property TrackingMode $tracking_mode
 * @property bool $track_stock
 * @property bool $is_active
 * @property string|null $image_path
 * @property string $slug
 * @property bool $is_online listed in the online shop
 * @property bool $is_featured
 * @property list<string>|null $gallery more pictures, by path
 * @property list<array{name: array<string, string|null>, value: array<string, string|null>}>|null $specifications
 * @property string|null $meta_title
 * @property string|null $meta_description
 */
#[Fillable([
    'category_id', 'brand_id', 'unit_id', 'tax_rate_id', 'name', 'description',
    'tracking_mode', 'track_stock', 'is_active', 'image_path',
    'slug', 'is_online', 'is_featured', 'gallery', 'specifications', 'meta_title', 'meta_description',
])]
class Product extends Model
{
    use BelongsToCompany, HasCompanySlug, HasImages, RecordsActivity, SoftDeletes, Translatable;

    /** @use HasFactory<ProductFactory> */
    use HasFactory;

    public const string IMAGE_DISK = ResponsiveImages::DISK;

    /**
     * @var list<string>
     */
    public array $translatable = ['name', 'description', 'meta_title', 'meta_description'];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'category_id' => null,
        'brand_id' => null,
        'unit_id' => null,
        'tax_rate_id' => null,
        'description' => null,
        'tracking_mode' => 'none',
        'track_stock' => true,
        'is_active' => true,
        'image_path' => null,
        'is_online' => false,
        'is_featured' => false,
        'gallery' => null,
        'specifications' => null,
        'meta_title' => null,
        'meta_description' => null,
    ];

    protected function casts(): array
    {
        return [
            'tracking_mode' => TrackingMode::class,
            'track_stock' => 'boolean',
            'is_active' => 'boolean',
            'is_online' => 'boolean',
            'is_featured' => 'boolean',
            'gallery' => 'array',
            'specifications' => 'array',
        ];
    }

    protected static function booted(): void
    {
        // Lots and serial numbers come with the plans that include them.
        static::saving(function (Product $product): void {
            if ($product->isDirty('tracking_mode') && $product->tracking_mode !== TrackingMode::None) {
                PlanLimits::ensureFeature(app(CurrentCompany::class)->require(), 'batch_serial');
            }
        });

        // Variants go with their product; both stay in the database for stock history.
        static::softDeleted(function (Product $product): void {
            $product->variants()->delete();
        });

        // Old shop links keep working, unless another product has taken the address.
        static::saved(function (Product $product): void {
            $previous = $product->getOriginal('slug');

            if ($previous === $product->slug) {
                return;
            }

            ProductSlug::query()->where('slug', $product->slug)->delete();

            if (is_string($previous)) {
                ProductSlug::query()->updateOrCreate(['slug' => $previous], ['product_id' => $product->id]);
            }
        });
    }

    /**
     * @return list<string>
     */
    protected static function imageColumns(): array
    {
        return ['image_path', 'gallery'];
    }

    protected function slugSource(): string
    {
        return (string) $this->getTranslation('name', 'en');
    }

    /**
     * Its pictures in order, the main one first.
     *
     * @return list<string>
     */
    public function images(): array
    {
        return array_values(array_filter([$this->image_path, ...($this->gallery ?? [])]));
    }

    public static function imageDirectory(int $companyId): string
    {
        return "companies/{$companyId}/products";
    }

    /**
     * @return BelongsTo<Category, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * @return BelongsTo<Brand, $this>
     */
    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    /**
     * @return BelongsTo<Unit, $this>
     */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    /**
     * @return BelongsTo<TaxRate, $this>
     */
    public function taxRate(): BelongsTo
    {
        return $this->belongsTo(TaxRate::class);
    }

    /**
     * @return HasMany<ProductVariant, $this>
     */
    public function variants(): HasMany
    {
        // Variants loaded through the product get it as their `product` relation.
        return $this->hasMany(ProductVariant::class)->chaperone('product');
    }

    /**
     * Stock of all the product's variants, in every warehouse.
     *
     * @return HasManyThrough<StockLevel, ProductVariant, $this>
     */
    public function stockLevels(): HasManyThrough
    {
        return $this->hasManyThrough(StockLevel::class, ProductVariant::class)->withTrashedParents();
    }
}

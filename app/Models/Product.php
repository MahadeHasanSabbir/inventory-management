<?php

namespace App\Models;

use App\Billing\PlanLimits;
use App\Enums\TrackingMode;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\RecordsActivity;
use App\Models\Concerns\Translatable;
use App\Support\Tenancy\CurrentCompany;
use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;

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
 */
#[Fillable([
    'category_id', 'brand_id', 'unit_id', 'tax_rate_id', 'name', 'description',
    'tracking_mode', 'track_stock', 'is_active', 'image_path',
])]
class Product extends Model
{
    use BelongsToCompany, RecordsActivity, SoftDeletes, Translatable;

    /** @use HasFactory<ProductFactory> */
    use HasFactory;

    public const string IMAGE_DISK = 'public';

    /**
     * @var list<string>
     */
    public array $translatable = ['name', 'description'];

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
    ];

    protected function casts(): array
    {
        return [
            'tracking_mode' => TrackingMode::class,
            'track_stock' => 'boolean',
            'is_active' => 'boolean',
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

        static::updated(function (Product $product): void {
            $previous = $product->getOriginal('image_path');

            if ($product->wasChanged('image_path') && is_string($previous)) {
                Storage::disk(self::IMAGE_DISK)->delete($previous);
            }
        });

        static::forceDeleted(function (Product $product): void {
            if ($product->image_path !== null) {
                Storage::disk(self::IMAGE_DISK)->delete($product->image_path);
            }
        });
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

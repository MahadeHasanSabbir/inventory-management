<?php

namespace App\Models;

use App\Enums\TrackingMode;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\RecordsActivity;
use App\Support\Money\MoneyCast;
use Brick\Money\Money;
use Database\Factories\ProductVariantFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\SoftDeletingScope;

/**
 * The stocked, priced and scanned unit of a product, e.g. "T-shirt · Red / L".
 * Prices are in the company's base currency.
 *
 * @property int $id
 * @property int $company_id
 * @property int $product_id
 * @property string $sku
 * @property string|null $barcode
 * @property array<string, string>|null $options
 * @property Money $price
 * @property Money|null $compare_at_price before an offer; shown crossed out when above the price
 * @property Money $cost
 * @property string $avg_cost
 * @property string $reorder_point
 * @property string $safety_stock
 * @property int|null $lead_time_days
 * @property int|null $preferred_supplier_id
 * @property bool $is_active
 * @property-read Product $product
 * @property-read Supplier|null $preferredSupplier
 */
#[Fillable([
    'sku', 'barcode', 'options', 'price', 'compare_at_price', 'cost',
    'reorder_point', 'safety_stock', 'lead_time_days', 'preferred_supplier_id', 'is_active',
])]
class ProductVariant extends Model
{
    use BelongsToCompany, RecordsActivity, SoftDeletes;

    /** @use HasFactory<ProductVariantFactory> */
    use HasFactory;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'barcode' => null,
        'options' => null,
        'price' => 0,
        'compare_at_price' => null,
        'cost' => 0,
        'avg_cost' => '0',
        'reorder_point' => '0',
        'safety_stock' => '0',
        'lead_time_days' => null,
        'preferred_supplier_id' => null,
        'is_active' => true,
    ];

    /**
     * The average cost moves with every receipt; the stock ledger has it.
     *
     * @return list<string>
     */
    protected function activityIgnoredChanges(): array
    {
        return ['avg_cost'];
    }

    protected function casts(): array
    {
        return [
            'options' => 'array',
            'price' => MoneyCast::class,
            'compare_at_price' => MoneyCast::class,
            'cost' => MoneyCast::class,
            'avg_cost' => 'decimal:6',
            'reorder_point' => 'decimal:3',
            'safety_stock' => 'decimal:3',
            'lead_time_days' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (ProductVariant $variant): void {
            $variant->sku = trim($variant->sku);
            $variant->barcode = filled($variant->barcode) ? trim($variant->barcode) : null;
            $variant->options = filled($variant->options) ? $variant->options : null;
        });
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    /**
     * @return BelongsTo<Supplier, $this>
     */
    public function preferredSupplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'preferred_supplier_id');
    }

    /**
     * @return HasMany<StockLevel, $this>
     */
    public function stockLevels(): HasMany
    {
        return $this->hasMany(StockLevel::class);
    }

    /**
     * Variants a search term finds: part of the SKU, an exact (scanned) barcode,
     * or the product name in either language. Static (like Batch::whereExpiringWithin)
     * so it also works on the untyped builders of whereHas() closures.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public static function whereMatching(Builder $query, string $search): Builder
    {
        return $query->where(fn (Builder $query) => self::whereCode($query, $search)
            ->orWhereHas('product', fn (Builder $product) => $product->whereTranslationLike('name', $search)));
    }

    /**
     * Part of a SKU, or a barcode. Static like whereMatching().
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public static function whereCode(Builder $query, string $search): Builder
    {
        return $query->where(fn (Builder $query) => $query
            ->where('sku', 'like', '%'.addcslashes($search, '%_\\').'%')
            ->orWhere('barcode', $search));
    }

    /**
     * On sale: the variant and its product are active and not deleted.
     */
    public function isSellable(): bool
    {
        return ! $this->trashed() && $this->is_active && ! $this->product->trashed() && $this->product->is_active;
    }

    /**
     * Variants on sale (see isSellable()). Static like whereMatching().
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public static function whereSellable(Builder $query): Builder
    {
        return $query->where('is_active', true)->whereHas('product', fn (Builder $product) => $product->where('is_active', true));
    }

    /**
     * Variants whose stock is tracked (see Product::$track_stock). Static like whereMatching().
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public static function whereStocked(Builder $query): Builder
    {
        return $query->whereHas('product', fn (Builder $product) => $product->where('track_stock', true));
    }

    /**
     * Stocked items on sale with a reorder point whose stock available across
     * all warehouses has fallen to it. Static like whereMatching().
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public static function whereLowStock(Builder $query): Builder
    {
        return self::whereStocked(self::whereSellable($query))
            ->where('product_variants.reorder_point', '>', 0)
            ->whereRaw('(select coalesce(sum(stock_levels.available), 0) from stock_levels where stock_levels.product_variant_id = product_variants.id) <= product_variants.reorder_point');
    }

    /**
     * The preferred supplier, unless it has been deactivated.
     */
    public function activePreferredSupplier(): ?Supplier
    {
        $supplier = $this->preferredSupplier;

        return $supplier !== null && $supplier->is_active ? $supplier : null;
    }

    /**
     * Days from ordering to delivery: the item's own, else its supplier's, else the company default.
     */
    public function leadTimeDays(Company $company): int
    {
        return $this->lead_time_days
            ?? $this->activePreferredSupplier()->lead_time_days
            ?? $company->defaultLeadTimeDays();
    }

    /**
     * Whether quantities may have decimals: only for units that allow them,
     * never for serial-tracked items (one serial per unit).
     */
    public function allowsFractions(): bool
    {
        return $this->product->tracking_mode !== TrackingMode::Serial && ($this->product->unit->allows_decimal ?? false);
    }

    /**
     * "Red / L", or null for a simple product.
     */
    public function optionsLabel(): ?string
    {
        return $this->options === null ? null : implode(' / ', array_values($this->options));
    }

    /**
     * "T-shirt · Red / L", in the current language.
     */
    public function displayName(): string
    {
        $options = $this->optionsLabel();

        return $this->product->name.($options !== null ? ' · '.$options : '');
    }

    /**
     * The variant each line names, by line index (null when none matches):
     * by variant_id, else by SKU (any case). One query for all lines.
     *
     * @param  array<int, array{variant_id?: int|string|null, sku?: string|null}>  $lines
     * @param  list<string>  $with
     * @return array<int, ?self>
     */
    public static function forLines(array $lines, array $with = ['product'], bool $withTrashed = false): array
    {
        $ids = array_values(array_filter(array_column($lines, 'variant_id'), filled(...)));
        $skus = array_values(array_filter(array_column($lines, 'sku'), filled(...)));

        $found = static::query()
            ->when($withTrashed, fn (Builder $query) => $query->withoutGlobalScope(SoftDeletingScope::class))
            ->with($with)
            ->where(fn (Builder $query) => $query->whereIn('id', $ids)->orWhereIn('sku', $skus))
            ->get();

        return array_map(fn (array $line): ?self => filled($line['variant_id'] ?? null)
            ? $found->firstWhere('id', (int) $line['variant_id'])
            : $found->first(fn (self $variant): bool => strcasecmp($variant->sku, (string) ($line['sku'] ?? '')) === 0),
            $lines);
    }
}

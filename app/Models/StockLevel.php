<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\WrittenByStockService;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Quantity of a variant (and batch) in a warehouse. "available" is a stored
 * generated column: on_hand - reserved.
 *
 * @property int $id
 * @property int $company_id
 * @property int $product_variant_id
 * @property int $warehouse_id
 * @property int|null $batch_id
 * @property string $on_hand
 * @property string $reserved
 * @property string $available
 * @property-read ProductVariant $variant
 * @property-read Warehouse $warehouse
 * @property-read Batch|null $batch
 */
#[Fillable(['product_variant_id', 'warehouse_id', 'batch_id', 'on_hand', 'reserved'])]
class StockLevel extends Model
{
    use BelongsToCompany, WrittenByStockService;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'batch_id' => null,
        'on_hand' => '0',
        'reserved' => '0',
    ];

    protected function casts(): array
    {
        return [
            'on_hand' => 'decimal:3',
            'reserved' => 'decimal:3',
            'available' => 'decimal:3',
        ];
    }

    /**
     * The one row for a variant, warehouse and batch (no batch: batch_key 0, so the unique index holds).
     *
     * @param  Builder<StockLevel>  $query
     */
    public function scopeAt(Builder $query, int $variantId, int $warehouseId, ?int $batchId = null): void
    {
        $query->where('product_variant_id', $variantId)
            ->where('warehouse_id', $warehouseId)
            ->where('batch_key', $batchId ?? 0);
    }

    /**
     * Lots in stock that expire within $days, already expired ones included.
     * Static (like Batch::whereExpiringWithin) for untyped builders.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public static function whereExpiringWithin(Builder $query, int $days): Builder
    {
        return $query->where('stock_levels.on_hand', '>', 0)
            ->whereHas('batch', fn (Builder $batch) => Batch::whereExpiringWithin($batch, $days));
    }

    /**
     * @return BelongsTo<ProductVariant, $this>
     */
    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id')->withTrashed();
    }

    /**
     * @return BelongsTo<Warehouse, $this>
     */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    /**
     * @return BelongsTo<Batch, $this>
     */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(Batch::class);
    }
}

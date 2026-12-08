<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An item's demand and reorder suggestion at one warehouse, as last worked out by
 * App\Services\Forecasting\VariantMetricsRefresher. Never edited by hand.
 *
 * @property int $id
 * @property int $company_id
 * @property int $product_variant_id
 * @property int $warehouse_id
 * @property string $velocity_30d
 * @property string $velocity_90d
 * @property string $velocity
 * @property string $available
 * @property string $on_order
 * @property string|null $days_of_cover
 * @property int $lead_time_days
 * @property string $suggested_reorder_qty
 * @property Carbon $computed_at
 * @property-read ProductVariant $variant
 * @property-read Warehouse $warehouse
 */
class VariantMetric extends Model
{
    use BelongsToCompany;

    /**
     * computed_at to the microsecond: a refresh deletes rows older than its own stamp,
     * so two runs within one second must still tell their rows apart.
     */
    public const string STAMP_FORMAT = 'Y-m-d H:i:s.u';

    public $timestamps = false;

    protected $dateFormat = self::STAMP_FORMAT;

    protected function casts(): array
    {
        return [
            'velocity_30d' => 'decimal:4',
            'velocity_90d' => 'decimal:4',
            'velocity' => 'decimal:4',
            'available' => 'decimal:3',
            'on_order' => 'decimal:3',
            'days_of_cover' => 'decimal:1',
            'lead_time_days' => 'integer',
            'suggested_reorder_qty' => 'decimal:3',
            'computed_at' => 'datetime',
        ];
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
     * Rows with something to order (see needsReorder()). Static like
     * ProductVariant::whereSellable(), for the untyped builders of table filters.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public static function whereNeedsReorder(Builder $query): Builder
    {
        return $query->where('suggested_reorder_qty', '>', 0);
    }

    public function needsReorder(): bool
    {
        return BigDecimal::of($this->suggested_reorder_qty)->isPositive();
    }

    /**
     * The suggestion as a line for CreateReorderPurchaseOrders.
     *
     * @return array{product_variant_id: int, warehouse_id: int, quantity: string}
     */
    public function reorderLine(): array
    {
        return [
            'product_variant_id' => $this->product_variant_id,
            'warehouse_id' => $this->warehouse_id,
            'quantity' => $this->suggested_reorder_qty,
        ];
    }

    /**
     * Whether the stock runs out before a new order could arrive.
     */
    public function runsOutBeforeDelivery(): bool
    {
        return $this->days_of_cover !== null && (float) $this->days_of_cover < $this->lead_time_days;
    }
}

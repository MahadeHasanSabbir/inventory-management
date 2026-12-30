<?php

namespace App\Services\Forecasting;

use App\Enums\PurchaseOrderStatus;
use App\Models\Company;
use App\Models\ProductVariant;
use App\Models\PurchaseOrderItem;
use App\Models\StockLevel;
use App\Models\VariantMetric;
use App\Models\Warehouse;
use App\Support\Tenancy\CurrentCompany;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Rebuilds the current company's variant_metrics: velocity, stock position,
 * days of cover and the reorder suggestion of every stocked item on sale, per
 * warehouse. Reorder point, safety stock and lead time are the item's, and
 * apply at each warehouse. Run nightly (inventory:compute-metrics), from the
 * reorder page, and for the items on purchase orders made from suggestions.
 */
final class VariantMetricsRefresher
{
    private const int CHUNK = 500;

    public function __construct(
        private readonly CurrentCompany $current,
        private readonly VelocityCalculator $velocities,
        private readonly ReorderSuggester $suggester,
    ) {}

    /**
     * @param  list<int>|null  $variantIds  only these items; null for all
     * @return int the number of item-and-warehouse rows worked out
     */
    public function refresh(?array $variantIds = null): int
    {
        $company = $this->current->require();
        // Every row written now carries this stamp, so whatever is older afterwards is stale.
        $stamp = now()->format(VariantMetric::STAMP_FORMAT);
        $reviewDays = $company->reorderReviewDays();
        $warehouses = Warehouse::query()->where('is_active', true)->pluck('id')->all();
        $defaultWarehouse = Warehouse::default()?->id;
        $count = 0;

        $items = ProductVariant::whereStocked(ProductVariant::whereSellable(ProductVariant::query()))
            ->when($variantIds !== null, fn (Builder $query) => $query->whereIn('id', $variantIds))
            ->with(['product.unit', 'preferredSupplier']);

        $items->chunkById(self::CHUNK, function (Collection $variants) use ($company, $stamp, $reviewDays, $warehouses, $defaultWarehouse, &$count): void {
            $ids = $variants->modelKeys();
            $velocities = $this->velocities->forVariants($ids, now());
            $available = $this->available($ids);
            $onOrder = $this->onOrder($ids);
            $rows = [];

            foreach ($variants as $variant) {
                // Active warehouses it has been stocked at or is on order for; else the default one,
                // so a new item with a reorder point is still suggested.
                $at = array_intersect(
                    array_unique([...array_keys($velocities[$variant->id] ?? []), ...array_keys($onOrder[$variant->id] ?? [])]),
                    $warehouses,
                );
                $at = $at === [] && $defaultWarehouse !== null ? [$defaultWarehouse] : $at;

                foreach ($at as $warehouseId) {
                    $rows[] = $this->row(
                        $company,
                        $variant,
                        $warehouseId,
                        $reviewDays,
                        $velocities[$variant->id][$warehouseId] ?? VelocityCalculator::none(),
                        BigDecimal::of($available[$variant->id][$warehouseId] ?? '0'),
                        BigDecimal::of($onOrder[$variant->id][$warehouseId] ?? '0'),
                    ) + ['computed_at' => $stamp];
                }
            }

            if ($rows !== []) {
                VariantMetric::query()->upsert($rows, ['company_id', 'product_variant_id', 'warehouse_id']);
            }

            $count += count($rows);
        });

        // Items no longer stocked or on sale, and warehouses no longer forecast at.
        VariantMetric::query()
            ->when($variantIds !== null, fn (Builder $query) => $query->whereIn('product_variant_id', $variantIds))
            ->where('computed_at', '<', $stamp)
            ->delete();

        return $count;
    }

    /**
     * @param  array{velocity_30d: BigDecimal, velocity_90d: BigDecimal, velocity: BigDecimal}  $velocity
     * @return array<string, mixed>
     */
    private function row(Company $company, ProductVariant $variant, int $warehouseId, int $reviewDays, array $velocity, BigDecimal $available, BigDecimal $onOrder): array
    {
        $leadTime = $variant->leadTimeDays($company);
        $cover = $this->suggester->daysOfCover($available, $velocity['velocity']);

        return [
            'company_id' => $company->id,
            'product_variant_id' => $variant->id,
            'warehouse_id' => $warehouseId,
            'velocity_30d' => (string) $velocity['velocity_30d'],
            'velocity_90d' => (string) $velocity['velocity_90d'],
            'velocity' => (string) $velocity['velocity'],
            'available' => (string) $available,
            'on_order' => (string) $onOrder,
            'days_of_cover' => $cover === null ? null : (string) $cover,
            'lead_time_days' => $leadTime,
            'suggested_reorder_qty' => (string) $this->suggester->suggest(
                $velocity['velocity'],
                $leadTime,
                $reviewDays,
                BigDecimal::of($variant->safety_stock),
                BigDecimal::of($variant->reorder_point),
                $available,
                $onOrder,
                wholeUnits: ! $variant->allowsFractions(),
            ),
        ];
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, array<int, string>> variant id => warehouse id => available
     */
    private function available(array $ids): array
    {
        $available = [];

        StockLevel::query()
            ->whereIn('product_variant_id', $ids)
            ->groupBy('product_variant_id', 'warehouse_id')
            ->selectRaw('product_variant_id, warehouse_id, sum(available) as total')
            ->get()
            ->each(function (StockLevel $level) use (&$available): void {
                $available[$level->product_variant_id][$level->warehouse_id] = (string) $level->getAttribute('total');
            });

        return $available;
    }

    /**
     * Quantities still to arrive at each warehouse on drafts and open orders.
     * Drafts count so that a suggestion turned into a draft order is not
     * suggested again.
     *
     * @param  list<int>  $ids
     * @return array<int, array<int, string>> variant id => warehouse id => outstanding
     */
    private function onOrder(array $ids): array
    {
        $onOrder = [];

        PurchaseOrderItem::query()
            ->join('purchase_orders', 'purchase_orders.id', '=', 'purchase_order_items.purchase_order_id')
            ->whereIn('purchase_order_items.product_variant_id', $ids)
            ->whereIn('purchase_orders.status', [PurchaseOrderStatus::Draft, ...PurchaseOrderStatus::open()])
            ->groupBy('purchase_order_items.product_variant_id', 'purchase_orders.warehouse_id')
            ->selectRaw('purchase_order_items.product_variant_id, purchase_orders.warehouse_id, sum(greatest(purchase_order_items.quantity - purchase_order_items.received_quantity, 0)) as outstanding')
            ->get()
            ->each(function (PurchaseOrderItem $item) use (&$onOrder): void {
                $onOrder[$item->product_variant_id][(int) $item->getAttribute('warehouse_id')] = (string) $item->getAttribute('outstanding');
            });

        return $onOrder;
    }
}

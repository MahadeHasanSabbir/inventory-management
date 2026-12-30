<?php

namespace App\Services\Inventory;

use App\Models\Batch;
use App\Models\StockLevel;
use App\Models\Warehouse;
use App\Support\Inventory\Quantity;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

/**
 * What can be sold now, per variant and warehouse: available stock (on hand
 * less reserved) in active warehouses, leaving out expired lots. Read-only;
 * used by the API and outbound webhooks. Reads in bulk, so a page of
 * products costs one query.
 */
final class SellableStock
{
    /**
     * @param  iterable<int>  $variantIds
     * @return array<int, array<int, BigDecimal>> variant id => warehouse id => available
     */
    public function byWarehouse(iterable $variantIds, ?int $warehouseId = null): array
    {
        $ids = collect($variantIds)->map(fn (mixed $id): int => (int) $id)->unique()->values();

        if ($ids->isEmpty()) {
            return [];
        }

        $rows = $this->levels($warehouseId)
            ->whereIn('stock_levels.product_variant_id', $ids)
            ->groupBy('stock_levels.product_variant_id', 'stock_levels.warehouse_id')
            ->toBase()
            ->get([
                'stock_levels.product_variant_id as variant_id',
                'stock_levels.warehouse_id as warehouse_id',
                DB::raw('SUM(stock_levels.available) as available'),
            ]);

        $result = [];

        foreach ($rows as $row) {
            $result[(int) $row->variant_id][(int) $row->warehouse_id] = BigDecimal::of((string) $row->available)->toScale(Quantity::SCALE);
        }

        return $result;
    }

    /**
     * Stock levels that count as sellable, joined to their warehouse and lot.
     *
     * @return Builder<StockLevel>
     */
    public function levels(?int $warehouseId = null): Builder
    {
        $today = Batch::today()->toDateString();

        return StockLevel::query()
            ->join('warehouses', fn (JoinClause $join) => $join
                ->on('warehouses.id', '=', 'stock_levels.warehouse_id')
                ->where('warehouses.is_active', true))
            ->leftJoin('batches', 'batches.id', '=', 'stock_levels.batch_id')
            ->where(fn ($query) => $query->whereNull('batches.expires_on')->orWhereDate('batches.expires_on', '>=', $today))
            ->when($warehouseId !== null, fn ($query) => $query->where('stock_levels.warehouse_id', $warehouseId));
    }

    /**
     * Total sellable stock per variant (variants without any: zero).
     *
     * @param  iterable<int>  $variantIds
     * @return array<int, BigDecimal>
     */
    public function totals(iterable $variantIds, ?int $warehouseId = null): array
    {
        $ids = collect($variantIds)->map(fn (mixed $id): int => (int) $id)->unique();
        $byWarehouse = $this->byWarehouse($ids, $warehouseId);

        return $ids->mapWithKeys(fn (int $id): array => [
            $id => array_reduce(
                $byWarehouse[$id] ?? [],
                fn (BigDecimal $sum, BigDecimal $available): BigDecimal => $sum->plus($available),
                BigDecimal::zero()->toScale(Quantity::SCALE),
            ),
        ])->all();
    }

    /**
     * The company's active warehouses, by id, for labelling availability.
     *
     * @return Collection<int, Warehouse>
     */
    public function warehouses(): Collection
    {
        return Warehouse::query()->where('is_active', true)->orderByDesc('is_default')->orderBy('name')->get()->keyBy('id');
    }
}

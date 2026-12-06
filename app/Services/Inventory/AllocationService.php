<?php

namespace App\Services\Inventory;

use App\Models\Batch;
use App\Models\ProductVariant;
use App\Models\StockLevel;
use App\Models\Warehouse;
use Brick\Math\BigDecimal;

/**
 * Picks which batches stock comes from: first-expiry-first-out (FEFO). Batches
 * without an expiry date go last; expired batches are skipped for sales.
 */
final class AllocationService
{
    /**
     * @return list<array{batch: Batch, quantity: BigDecimal}>
     *
     * @throws StockException when the batches do not hold enough
     */
    public function fefo(ProductVariant $variant, Warehouse $warehouse, BigDecimal $quantity, bool $skipExpired): array
    {
        $levels = StockLevel::query()
            ->with('batch')
            ->join('batches', 'batches.id', '=', 'stock_levels.batch_id')
            ->where('stock_levels.product_variant_id', $variant->id)
            ->where('stock_levels.warehouse_id', $warehouse->id)
            ->where('stock_levels.available', '>', 0)
            ->orderByRaw('batches.expires_on IS NULL')
            ->orderBy('batches.expires_on')
            ->orderBy('batches.id')
            ->select('stock_levels.*')
            ->get();

        $allocations = [];
        $remaining = $quantity;
        $usable = BigDecimal::zero();

        foreach ($levels as $level) {
            /** @var Batch $batch */
            $batch = $level->batch;

            if ($skipExpired && $batch->isExpired()) {
                continue;
            }

            $available = BigDecimal::of($level->available);
            $usable = $usable->plus($available);

            if ($remaining->isZero()) {
                continue;
            }

            $take = $available->isLessThan($remaining) ? $available : $remaining;
            $allocations[] = ['batch' => $batch, 'quantity' => $take];
            $remaining = $remaining->minus($take);
        }

        if ($remaining->isPositive()) {
            throw StockException::because('insufficient', [
                'item' => $variant->displayName(),
                'warehouse' => $warehouse->name,
                'available' => (string) $usable->toScale(3),
                'requested' => (string) $quantity->toScale(3),
            ]);
        }

        return $allocations;
    }
}

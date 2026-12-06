<?php

namespace App\Actions\Inventory;

use App\Enums\TrackingMode;
use App\Models\StockCount;
use App\Models\StockLevel;
use App\Services\Inventory\StockException;
use Illuminate\Support\Facades\DB;

/**
 * Lists everything the warehouse holds on a draft count, with the quantity
 * on hand now as "expected". Lines already on the count are kept. Serial
 * variants get one line per variant.
 */
final class AddStockCountLines
{
    /**
     * @return int lines added
     */
    public function __invoke(StockCount $count, ?int $categoryId = null): int
    {
        if (! $count->isDraft()) {
            throw StockException::because('not_draft');
        }

        return DB::transaction(function () use ($count, $categoryId): int {
            $existing = $count->lines()->get()->mapWithKeys(fn ($line) => ["{$line->product_variant_id}:".(int) $line->batch_id => true]);

            $levels = StockLevel::query()
                ->with('variant.product')
                ->where('warehouse_id', $count->warehouse_id)
                ->where('on_hand', '!=', 0)
                ->when($categoryId, fn ($query) => $query->whereHas('variant.product', fn ($product) => $product->where('category_id', $categoryId)))
                ->orderBy('product_variant_id')
                ->orderBy('batch_id')
                ->get();

            $added = 0;

            foreach ($levels as $level) {
                $serial = $level->variant->product->tracking_mode === TrackingMode::Serial;
                $key = "{$level->product_variant_id}:".($serial ? 0 : (int) $level->batch_id);

                if (isset($existing[$key])) {
                    continue;
                }

                $count->lines()->create([
                    'product_variant_id' => $level->product_variant_id,
                    'batch_id' => $serial ? null : $level->batch_id,
                    'expected' => $level->on_hand,
                ]);

                $existing[$key] = true;
                $added++;
            }

            return $added;
        });
    }
}

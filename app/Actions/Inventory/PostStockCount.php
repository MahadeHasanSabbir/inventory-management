<?php

namespace App\Actions\Inventory;

use App\Enums\DocumentStatus;
use App\Enums\TrackingMode;
use App\Models\StockCount;
use App\Models\User;
use App\Services\Inventory\StockException;
use App\Services\Inventory\StockService;
use Illuminate\Support\Facades\DB;

/**
 * Posts a count: every counted line's stock becomes the counted quantity
 * (serial lines: exactly the scanned units). Uncounted lines are left alone.
 */
final class PostStockCount
{
    public function __construct(private readonly StockService $stock) {}

    public function __invoke(StockCount $count, User $user): void
    {
        DB::transaction(function () use ($count, $user): void {
            $count = StockCount::query()->with('warehouse')->lockForUpdate()->findOrFail($count->id);

            if (! $count->isDraft()) {
                throw StockException::because('not_draft');
            }

            $lines = $count->lines()->with(['variant.product', 'batch'])->whereNotNull('counted')->get();

            if ($lines->isEmpty()) {
                throw StockException::because('nothing_counted');
            }

            $this->stock->lockVariants($lines->pluck('product_variant_id'));

            foreach ($lines as $line) {
                $serial = $line->variant->product->tracking_mode === TrackingMode::Serial;

                $this->stock->count(
                    $line->variant, $count->warehouse,
                    counted: $serial ? null : $line->counted,
                    batch: $line->batch,
                    serials: $serial ? ($line->serials ?? []) : null,
                    reference: $count,
                );
            }

            $count->forceFill([
                'status' => DocumentStatus::Posted,
                'posted_at' => now(),
                'posted_by' => $user->id,
            ])->save();
        });
    }
}

<?php

namespace App\Actions\Inventory;

use App\Enums\DocumentStatus;
use App\Enums\StockMovementType;
use App\Enums\TrackingMode;
use App\Models\Batch;
use App\Models\StockAdjustment;
use App\Models\StockAdjustmentLine;
use App\Models\User;
use App\Services\Inventory\StockException;
use App\Services\Inventory\StockService;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

/**
 * Posts a draft adjustment: every line's stock is added or removed at once,
 * or nothing is (one transaction).
 */
final class PostStockAdjustment
{
    public function __construct(private readonly StockService $stock) {}

    public function __invoke(StockAdjustment $adjustment, User $user): void
    {
        DB::transaction(function () use ($adjustment, $user): void {
            $adjustment = StockAdjustment::query()->lockForUpdate()->findOrFail($adjustment->id);

            if (! $adjustment->isDraft()) {
                throw StockException::because('not_draft');
            }

            $lines = $adjustment->lines()->with(['variant.product', 'batch'])->get();

            if ($lines->isEmpty()) {
                throw StockException::because('no_lines');
            }

            $this->stock->lockVariants($lines->pluck('product_variant_id'));

            foreach ($lines as $line) {
                $quantity = BigDecimal::of($line->quantity);

                if ($quantity->isPositive()) {
                    $this->stock->receive(
                        $line->variant, $adjustment->warehouse, $quantity, StockMovementType::Adjustment,
                        unitCost: $line->unit_cost,
                        batch: $this->batchFor($line),
                        serials: $line->serials ?? [],
                        reference: $adjustment,
                        note: $adjustment->reason->getLabel(),
                    );
                } elseif ($quantity->isNegative()) {
                    $this->stock->issue(
                        $line->variant, $adjustment->warehouse, $quantity->abs(), StockMovementType::Adjustment,
                        batch: $line->batch,
                        serials: $line->serials ?? [],
                        reference: $adjustment,
                        note: $adjustment->reason->getLabel(),
                    );
                }
            }

            $adjustment->forceFill([
                'status' => DocumentStatus::Posted,
                'posted_at' => now(),
                'posted_by' => $user->id,
            ])->save();
        });
    }

    /**
     * The existing batch, or a new lot typed on the line (kept if the lot already exists).
     */
    private function batchFor(StockAdjustmentLine $line): ?Batch
    {
        if ($line->batch !== null || $line->variant->product->tracking_mode !== TrackingMode::Batch || blank($line->lot_number)) {
            return $line->batch;
        }

        return Batch::query()->firstOrCreate(
            ['product_variant_id' => $line->product_variant_id, 'lot_number' => trim($line->lot_number)],
            ['manufactured_on' => $line->manufactured_on, 'expires_on' => $line->expires_on],
        );
    }
}

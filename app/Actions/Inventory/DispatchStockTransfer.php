<?php

namespace App\Actions\Inventory;

use App\Enums\StockMovementType;
use App\Enums\TransferStatus;
use App\Models\StockMovement;
use App\Models\StockTransfer;
use App\Models\User;
use App\Services\Inventory\StockException;
use App\Services\Inventory\StockService;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

/**
 * Step one of a transfer: takes the stock out of the source warehouse. It is
 * then in transit until received. A batch line without a batch is picked
 * first-expiry-first-out and split into one line per batch.
 */
final class DispatchStockTransfer
{
    public function __construct(private readonly StockService $stock) {}

    public function __invoke(StockTransfer $transfer, User $user): void
    {
        DB::transaction(function () use ($transfer, $user): void {
            $transfer = StockTransfer::query()->with(['fromWarehouse', 'toWarehouse'])->lockForUpdate()->findOrFail($transfer->id);

            if (! $transfer->isDraft()) {
                throw StockException::because('not_draft');
            }

            if ($transfer->from_warehouse_id === $transfer->to_warehouse_id) {
                throw StockException::because('same_warehouse');
            }

            if (! $transfer->toWarehouse->is_active) {
                throw StockException::because('warehouse_inactive', ['warehouse' => $transfer->toWarehouse->name]);
            }

            $lines = $transfer->lines()->with(['variant.product', 'batch'])->get();

            if ($lines->isEmpty()) {
                throw StockException::because('no_lines');
            }

            $this->stock->lockVariants($lines->pluck('product_variant_id'));

            foreach ($lines as $line) {
                $movements = $this->stock->issue(
                    $line->variant, $transfer->fromWarehouse, $line->quantity, StockMovementType::TransferOut,
                    batch: $line->batch,
                    serials: $line->serials ?? [],
                    reference: $transfer,
                );

                $byBatch = collect($movements)->groupBy(fn (StockMovement $movement): int => (int) $movement->batch_id);
                $first = true;

                foreach ($byBatch as $batchMovements) {
                    /** @var StockMovement $sample */
                    $sample = $batchMovements->first();
                    $values = [
                        'batch_id' => $sample->batch_id,
                        'quantity' => (string) $batchMovements
                            ->reduce(fn (BigDecimal $total, StockMovement $movement): BigDecimal => $total->minus($movement->quantity), BigDecimal::zero())
                            ->toScale(3),
                        'unit_cost' => $sample->unit_cost,
                    ];

                    if ($first) {
                        $line->forceFill($values)->save();
                        $first = false;
                    } else {
                        $line->replicate()->forceFill($values)->save();
                    }
                }
            }

            $transfer->forceFill([
                'status' => TransferStatus::InTransit,
                'dispatched_at' => now(),
                'dispatched_by' => $user->id,
            ])->save();
        });
    }
}

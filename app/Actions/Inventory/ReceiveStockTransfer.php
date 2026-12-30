<?php

namespace App\Actions\Inventory;

use App\Enums\StockMovementType;
use App\Enums\TransferStatus;
use App\Models\SerialNumber;
use App\Models\StockTransfer;
use App\Models\User;
use App\Services\Inventory\StockException;
use App\Services\Inventory\StockService;
use App\Support\Inventory\Quantity;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

/**
 * Step two of a transfer: puts what arrived into the destination warehouse,
 * at the cost it left with. Anything short stays recorded on the line as
 * lost in transit; missing serials are written off.
 */
final class ReceiveStockTransfer
{
    public function __construct(private readonly StockService $stock) {}

    /**
     * @param  array<int, string|int|null>  $received  line id => quantity received (default: all)
     * @param  array<int, list<string>>  $receivedSerials  line id => serials received (default: all)
     */
    public function __invoke(StockTransfer $transfer, User $user, array $received = [], array $receivedSerials = []): void
    {
        DB::transaction(function () use ($transfer, $user, $received, $receivedSerials): void {
            $transfer = StockTransfer::query()->with('toWarehouse')->lockForUpdate()->findOrFail($transfer->id);

            if ($transfer->status !== TransferStatus::InTransit) {
                throw StockException::because('not_in_transit');
            }

            $lines = $transfer->lines()->with(['variant.product', 'batch'])->get();
            $this->stock->lockVariants($lines->pluck('product_variant_id'));

            foreach ($lines as $line) {
                $dispatchedSerials = $line->serials ?? [];

                if ($dispatchedSerials !== []) {
                    $arrived = array_map(SerialNumber::normalise(...), $receivedSerials[$line->id] ?? $dispatchedSerials);
                    $unknown = array_diff($arrived, $dispatchedSerials);

                    if ($unknown !== []) {
                        throw StockException::because('serial_not_on_transfer', ['serial' => reset($unknown)]);
                    }

                    $quantity = BigDecimal::of(count($arrived));
                    $missing = array_values(array_diff($dispatchedSerials, $arrived));

                    if ($missing !== []) {
                        $this->stock->writeOffInTransit($line->variant, $missing);
                    }
                } else {
                    $arrived = [];
                    $quantity = Quantity::parse($received[$line->id] ?? $line->quantity, allowZero: true);
                }

                if ($quantity->isGreaterThan($line->quantity)) {
                    throw StockException::because('received_too_much', ['item' => $line->variant->displayName()]);
                }

                if ($quantity->isPositive()) {
                    $this->stock->receive(
                        $line->variant, $transfer->toWarehouse, $quantity, StockMovementType::TransferIn,
                        unitCost: $line->unit_cost,
                        batch: $line->batch,
                        serials: $arrived,
                        reference: $transfer,
                    );
                }

                $line->forceFill([
                    'received_quantity' => (string) $quantity->toScale(Quantity::SCALE),
                    'received_serials' => $dispatchedSerials === [] ? null : $arrived,
                ])->save();
            }

            $transfer->forceFill([
                'status' => TransferStatus::Received,
                'received_at' => now(),
                'received_by' => $user->id,
            ])->save();
        });
    }
}

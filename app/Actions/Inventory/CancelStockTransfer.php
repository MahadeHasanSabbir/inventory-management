<?php

namespace App\Actions\Inventory;

use App\Enums\TransferStatus;
use App\Models\StockTransfer;
use App\Services\Inventory\StockException;

/**
 * Cancels a transfer that has not been dispatched. Once stock is in transit
 * it must be received (record a short receipt for anything lost).
 */
final class CancelStockTransfer
{
    public function __invoke(StockTransfer $transfer): void
    {
        if (! $transfer->isDraft()) {
            throw StockException::because('not_draft');
        }

        $transfer->forceFill(['status' => TransferStatus::Cancelled])->save();
    }
}

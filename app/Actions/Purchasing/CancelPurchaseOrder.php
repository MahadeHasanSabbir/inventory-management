<?php

namespace App\Actions\Purchasing;

use App\Enums\PurchaseOrderStatus;
use App\Models\PurchaseOrder;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Cancels an order nothing has arrived for. Once goods are in, close the
 * order instead (ClosePurchaseOrder) so the receipts stay on record.
 */
final class CancelPurchaseOrder
{
    public function __invoke(PurchaseOrder $order, User $user): void
    {
        DB::transaction(function () use ($order, $user): void {
            $order = PurchaseOrder::query()->lockForUpdate()->findOrFail($order->id);

            if (! $order->status->isCancellable()) {
                throw PurchasingException::because('cannot_cancel');
            }

            $order->forceFill([
                'status' => PurchaseOrderStatus::Cancelled,
                'closed_at' => now(),
                'closed_by' => $user->id,
            ])->save();
        });
    }
}

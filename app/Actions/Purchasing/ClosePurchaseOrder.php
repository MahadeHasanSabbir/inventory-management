<?php

namespace App\Actions\Purchasing;

use App\Enums\PurchaseOrderStatus;
use App\Models\PurchaseOrder;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Closes a partially received order when the rest will not come. What was
 * received stays; nothing more can be received against it.
 */
final class ClosePurchaseOrder
{
    public function __invoke(PurchaseOrder $order, User $user): void
    {
        DB::transaction(function () use ($order, $user): void {
            $order = PurchaseOrder::query()->lockForUpdate()->findOrFail($order->id);

            if ($order->status !== PurchaseOrderStatus::PartiallyReceived) {
                throw PurchasingException::because('cannot_close');
            }

            $order->forceFill([
                'status' => PurchaseOrderStatus::Closed,
                'closed_at' => now(),
                'closed_by' => $user->id,
            ])->save();
        });
    }
}

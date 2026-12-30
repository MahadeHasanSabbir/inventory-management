<?php

namespace App\Actions\Purchasing;

use App\Enums\PurchaseOrderStatus;
use App\Models\PurchaseOrder;
use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

/**
 * Sends a draft to the supplier: the lines, currency and exchange rate are
 * fixed from here on, and goods can be received against it.
 */
final class PlacePurchaseOrder
{
    public function __invoke(PurchaseOrder $order, User $user): void
    {
        DB::transaction(function () use ($order, $user): void {
            $order = PurchaseOrder::query()->with('supplier')->lockForUpdate()->findOrFail($order->id);

            if (! $order->isDraft()) {
                throw PurchasingException::because('not_draft');
            }

            if (! $order->items()->exists()) {
                throw PurchasingException::because('no_items');
            }

            if (! $order->supplier->is_active) {
                throw PurchasingException::because('supplier_inactive', ['supplier' => $order->supplier->name]);
            }

            if (! BigDecimal::of($order->exchange_rate)->isPositive()) {
                throw PurchasingException::because('invalid_rate');
            }

            // Totals as placed, however the lines were written.
            $order->recalculateTotals();

            $order->forceFill([
                'status' => PurchaseOrderStatus::Ordered,
                'ordered_at' => now(),
                'ordered_by' => $user->id,
            ])->save();
        });
    }
}

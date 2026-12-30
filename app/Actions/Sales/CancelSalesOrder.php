<?php

namespace App\Actions\Sales;

use App\Enums\SalesOrderStatus;
use App\Models\SalesOrder;
use App\Models\ShopCouponUse;
use App\Models\User;
use App\Services\Inventory\StockService;
use Illuminate\Support\Facades\DB;

/**
 * Cancels an order that has not shipped, letting go of its reserved stock.
 * Money taken in advance must be refunded first.
 */
final class CancelSalesOrder
{
    public function __construct(private readonly StockService $stock) {}

    /**
     * @param  User|null  $user  null when a shop does it through the API
     */
    public function __invoke(SalesOrder $order, ?User $user): void
    {
        DB::transaction(function () use ($order, $user): void {
            $order = SalesOrder::query()->lockForUpdate()->findOrFail($order->id);

            if (! $order->status->isCancellable()) {
                throw SalesException::because('cannot_cancel');
            }

            if (! $order->paid_total->isZero()) {
                throw SalesException::because('has_payments');
            }

            // An online order gives its coupon back, and stops waiting for its payment.
            if (($delivery = $order->shopDelivery()) !== null) {
                ShopCouponUse::query()->where('sales_order_id', $order->id)->delete();
                $delivery->update(['payment_expires_at' => null]);
            }

            $this->stock->release($order);

            $order->forceFill([
                'status' => SalesOrderStatus::Cancelled,
                'cancelled_at' => now(),
                'cancelled_by' => $user?->id,
            ])->save();
        });
    }
}

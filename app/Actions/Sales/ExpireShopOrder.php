<?php

namespace App\Actions\Sales;

use App\Models\SalesOrder;
use App\Services\Shop\ShopPayments;
use Illuminate\Support\Facades\DB;

/**
 * Cancels an online order whose time to pay has passed, so its stock can be
 * sold again. SSLCommerz is asked one last time first, and while it can't be
 * reached the order is kept a little longer.
 */
final class ExpireShopOrder
{
    /** How long after its time an order waits for SSLCommerz to answer. */
    public const int GRACE_MINUTES = 30;

    public function __construct(
        private readonly ShopPayments $payments,
        private readonly CancelSalesOrder $cancel,
    ) {}

    /**
     * @return bool whether it was cancelled
     */
    public function __invoke(SalesOrder $order): bool
    {
        $asked = $this->payments->check($order);

        return DB::transaction(function () use ($order, $asked): bool {
            // Paid or cancelled in the meantime: no longer waiting.
            $order = SalesOrder::query()->lockForUpdate()->findOrFail($order->id);
            $expiresAt = $order->delivery?->payment_expires_at;

            if ($expiresAt === null || $expiresAt->isFuture() || (! $asked && $expiresAt->addMinutes(self::GRACE_MINUTES)->isFuture())) {
                return false;
            }

            ($this->cancel)($order, null);

            return true;
        });
    }
}

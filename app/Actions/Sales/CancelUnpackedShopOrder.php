<?php

namespace App\Actions\Sales;

use App\Models\SalesOrder;
use App\Models\Storefront;
use App\Services\Shop\ShopNotices;
use Illuminate\Support\Facades\DB;

/**
 * Cancels an online cash order that nobody packed in the days the shop
 * allows, so its stock can be sold again, and tells the staff.
 */
final class CancelUnpackedShopOrder
{
    public function __construct(
        private readonly CancelSalesOrder $cancel,
        private readonly ShopNotices $notices,
    ) {}

    /**
     * @return bool whether it was cancelled
     */
    public function __invoke(SalesOrder $order): bool
    {
        return DB::transaction(function () use ($order): bool {
            // Packed, paid or cancelled in the meantime: no longer waiting.
            $order = SalesOrder::query()->lockForUpdate()->findOrFail($order->id);

            if ($order->delivery?->unpackedUntil(Storefront::current()?->cod_cancel_days)?->isPast() !== true) {
                return false;
            }

            ($this->cancel)($order, null);
            $this->notices->unpacked($order);

            return true;
        });
    }
}

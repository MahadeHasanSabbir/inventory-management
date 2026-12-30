<?php

namespace App\Actions\Sales;

use App\Enums\DeliveryStatus;
use App\Models\SalesOrder;
use Illuminate\Support\Facades\DB;

/**
 * Staff report where an online order's parcel is. Shipping it and taking it
 * back are FulfilSalesOrder and ReturnSalesOrder, which move the stock too.
 */
final class UpdateDelivery
{
    /**
     * @param  array{courier?: string|null, tracking_code?: string|null, tracking_url?: string|null}  $shipment
     */
    public function __invoke(SalesOrder $order, DeliveryStatus $status, array $shipment): void
    {
        DB::transaction(function () use ($order, $status, $shipment): void {
            $order = SalesOrder::query()->lockForUpdate()->findOrFail($order->id);
            $delivery = $order->delivery;

            if ($delivery === null || ! in_array($status, $delivery->choices(), true)) {
                throw SalesException::because('delivery_status', ['status' => $status->getLabel()]);
            }

            $delivery->fill($shipment)->moveTo($status);
            $delivery->save();
        });
    }
}

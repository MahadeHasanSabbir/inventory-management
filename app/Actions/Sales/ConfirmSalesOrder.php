<?php

namespace App\Actions\Sales;

use App\Enums\SalesOrderStatus;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\User;
use App\Services\Inventory\StockService;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

/**
 * Accepts a draft: its stock is reserved in the order's warehouse (lots
 * first-expiry-first-out unless one was chosen), and its lines, customer,
 * warehouse, currency and exchange rate are fixed from here on. Fails
 * without reserving anything if any line is short.
 */
final class ConfirmSalesOrder
{
    public function __construct(private readonly StockService $stock) {}

    /**
     * @param  User|null  $user  null when a shop does it through the API
     */
    public function __invoke(SalesOrder $order, ?User $user): void
    {
        DB::transaction(function () use ($order, $user): void {
            $order = SalesOrder::query()->with(['customer', 'warehouse'])->lockForUpdate()->findOrFail($order->id);

            if (! $order->isDraft()) {
                throw SalesException::because('not_draft');
            }

            $items = $order->items()->with(['variant.product.unit', 'batch'])->get();

            if ($items->isEmpty()) {
                throw SalesException::because('no_items');
            }

            if ($order->customer !== null && ! $order->customer->is_active) {
                throw SalesException::because('customer_inactive', ['customer' => $order->customer->name]);
            }

            if (! $order->warehouse->is_active) {
                throw SalesException::because('warehouse_inactive', ['warehouse' => $order->warehouse->name]);
            }

            if (! BigDecimal::of($order->exchange_rate)->isPositive()) {
                throw SalesException::because('invalid_rate');
            }

            foreach ($items as $item) {
                if (! $item->variant->isSellable()) {
                    throw SalesException::because('item_inactive', ['item' => $item->variant->displayName()]);
                }
            }

            // Totals as confirmed, however the lines were written.
            $order->recalculateTotals();

            $stocked = $items->filter(fn (SalesOrderItem $item): bool => $item->variant->product->track_stock);
            $this->stock->lockVariants($stocked->pluck('product_variant_id'));

            foreach ($stocked as $item) {
                $this->stock->reserve($item->variant, $order->warehouse, $item->quantity, $order, $item->batch);
            }

            $order->forceFill([
                'status' => SalesOrderStatus::Confirmed,
                'confirmed_at' => now(),
                'confirmed_by' => $user?->id,
            ])->save();
        });
    }
}

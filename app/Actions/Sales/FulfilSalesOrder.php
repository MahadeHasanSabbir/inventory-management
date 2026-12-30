<?php

namespace App\Actions\Sales;

use App\Enums\DeliveryStatus;
use App\Enums\SalesOrderStatus;
use App\Enums\StockMovementType;
use App\Models\Invoice;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\User;
use App\Services\Inventory\StockService;
use App\Support\Inventory\Quantity;
use App\Support\Tenancy\CurrentCompany;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

/**
 * Ships a confirmed order in full: its reserved stock is issued (serial items
 * need one serial per unit), each line's cost is taken for profit reports,
 * what shipped from which lot is recorded for returns, and the invoice is
 * issued, due after the customer's payment terms. An online order's delivery
 * becomes shipped.
 */
final class FulfilSalesOrder
{
    public function __construct(private readonly StockService $stock) {}

    /**
     * @param  array<int|string, array<int, string>|null>  $serials  by sales order item id
     * @param  array{courier?: string|null, tracking_code?: string|null, tracking_url?: string|null}  $shipment  online orders
     */
    public function __invoke(SalesOrder $order, User $user, array $serials = [], array $shipment = []): Invoice
    {
        return DB::transaction(function () use ($order, $user, $serials, $shipment): Invoice {
            $order = SalesOrder::query()->with(['customer', 'warehouse'])->lockForUpdate()->findOrFail($order->id);

            if ($order->status !== SalesOrderStatus::Confirmed) {
                throw SalesException::because('not_confirmed');
            }

            $delivery = $order->shopDelivery();

            if ($delivery?->awaitsPayment()) {
                throw SalesException::because('awaits_payment');
            }

            $items = $order->items()->with(['variant.product.unit', 'batch'])->get();
            $this->stock->lockVariants($items->pluck('product_variant_id'));

            foreach ($items as $item) {
                $this->ship($order, $item, array_values($serials[$item->id] ?? []));
            }

            $today = app(CurrentCompany::class)->require()->today();

            $invoice = Invoice::query()->forceCreate([
                'sales_order_id' => $order->id,
                'issued_on' => $today->toDateString(),
                'due_on' => $today->copy()->addDays($order->customer->payment_terms_days ?? 0)->toDateString(),
                'created_by' => $user->id,
            ]);

            $order->forceFill([
                'status' => SalesOrderStatus::Fulfilled,
                'fulfilled_at' => now(),
                'fulfilled_by' => $user->id,
            ])->save();

            if ($delivery !== null) {
                $delivery->fill($shipment)->moveTo(DeliveryStatus::Shipped);
                $delivery->save();
            }

            return $invoice;
        });
    }

    /**
     * @param  list<string>  $serials
     */
    private function ship(SalesOrder $order, SalesOrderItem $item, array $serials): void
    {
        $variant = $item->variant;

        // Services and other unstocked items: nothing to issue; their cost is the list cost.
        if (! $variant->product->track_stock) {
            $item->unit_cost = (string) $variant->cost->getAmount();
            $item->save();

            return;
        }

        $movements = $this->stock->issue(
            $variant, $order->warehouse, $item->quantity, StockMovementType::Sale,
            batch: $item->batch,
            serials: $serials,
            reference: $order,
            note: $order->number,
        );

        $item->unit_cost = $movements[0]->unit_cost;
        $item->save();

        foreach ($movements as $movement) {
            $item->allocations()->create([
                'batch_id' => $movement->batch_id,
                'serial_number_id' => $movement->serial_number_id,
                'quantity' => (string) BigDecimal::of($movement->quantity)->abs()->toScale(Quantity::SCALE),
            ]);
        }
    }
}

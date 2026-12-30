<?php

namespace App\Actions\Purchasing;

use App\Enums\PurchaseOrderStatus;
use App\Models\ProductVariant;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Forecasting\VariantMetricsRefresher;
use App\Support\Inventory\Quantity;
use App\Support\Money\CurrencyConverter;
use App\Support\Money\MissingExchangeRate;
use App\Support\Tenancy\CurrentCompany;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;

/**
 * Turns reorder suggestions into draft purchase orders: one per supplier
 * (each item's preferred supplier, or the fallback given) and warehouse
 * the stock is for. Drafts stay editable; someone with purchasing.order places them.
 *
 * Unit costs are the last price paid to that supplier in its currency, else
 * the item's list cost converted at today's rate.
 */
final class CreateReorderPurchaseOrders
{
    public function __construct(
        private readonly CurrentCompany $current,
        private readonly CurrencyConverter $converter,
        private readonly VariantMetricsRefresher $metrics,
    ) {}

    /**
     * @param  iterable<array{product_variant_id: int, warehouse_id: int, quantity: string|int|BigDecimal}>  $lines  what to order, delivered where
     * @param  Supplier|null  $fallback  for items without an active preferred supplier
     * @return list<PurchaseOrder>
     */
    public function __invoke(iterable $lines, User $user, ?Supplier $fallback = null): array
    {
        // variant id => warehouse id => quantity; the same pair twice adds up.
        $wanted = [];

        foreach ($lines as $line) {
            $quantity = Quantity::parse($line['quantity'], allowZero: true);

            if ($quantity->isPositive()) {
                $current = $wanted[$line['product_variant_id']][$line['warehouse_id']] ?? BigDecimal::zero();
                $wanted[$line['product_variant_id']][$line['warehouse_id']] = $current->plus($quantity);
            }
        }

        if ($wanted === []) {
            throw PurchasingException::because('nothing_to_reorder');
        }

        if ($fallback !== null && ! $fallback->is_active) {
            throw PurchasingException::because('supplier_inactive', ['supplier' => $fallback->name]);
        }

        $variants = ProductVariant::query()
            ->with(['product.unit', 'product.taxRate', 'preferredSupplier'])
            ->findOrFail(array_keys($wanted))
            ->keyBy('id');

        $warehouses = Warehouse::query()
            ->findOrFail(array_values(array_unique(array_merge(...array_map(array_keys(...), array_values($wanted))))))
            ->keyBy('id');

        foreach ($warehouses as $warehouse) {
            if (! $warehouse->is_active) {
                throw PurchasingException::because('warehouse_inactive', ['warehouse' => $warehouse->name]);
            }
        }

        $suppliers = $variants->map(fn (ProductVariant $variant): ?Supplier => $variant->activePreferredSupplier() ?? $fallback);
        $unsupplied = $suppliers->filter(fn (?Supplier $supplier): bool => $supplier === null)->keys();

        if ($unsupplied->isNotEmpty()) {
            throw PurchasingException::because('no_supplier', [
                'items' => $variants->only($unsupplied->all())->sortBy('sku')->pluck('sku')->implode(', '),
            ]);
        }

        // One draft per supplier and delivery warehouse.
        $groups = [];

        foreach ($wanted as $variantId => $byWarehouse) {
            $supplier = $suppliers->get($variantId);

            foreach ($byWarehouse as $warehouseId => $quantity) {
                $groups[$supplier->id][$warehouseId][] = [$variants->get($variantId), $quantity];
            }
        }

        $lastPrices = $this->lastPrices($variants->keys()->all());

        $orders = DB::transaction(function () use ($groups, $suppliers, $warehouses, $lastPrices, $user): array {
            $orders = [];
            $bySupplierId = $suppliers->filter()->keyBy('id');

            foreach ($groups as $supplierId => $byWarehouse) {
                foreach ($byWarehouse as $warehouseId => $items) {
                    $orders[] = $this->draft($bySupplierId->get($supplierId), $warehouses->get($warehouseId), $items, $lastPrices, $user);
                }
            }

            return collect($orders)
                ->sortBy(fn (PurchaseOrder $order): string => $order->supplier->name.' '.$order->warehouse->name)
                ->values()
                ->all();
        });

        // The new drafts count as on order: take them off the suggestions now rather than tonight.
        $this->metrics->refresh($variants->keys()->all());

        return $orders;
    }

    /**
     * @param  list<array{0: ProductVariant, 1: BigDecimal}>  $items
     * @param  array<int, array<int, array<string, string>>>  $lastPrices  see lastPrices()
     */
    private function draft(Supplier $supplier, Warehouse $warehouse, array $items, array $lastPrices, User $user): PurchaseOrder
    {
        $today = $this->current->require()->today();

        try {
            $rate = $this->converter->rate($supplier->currency, $today);
        } catch (MissingExchangeRate) {
            throw PurchasingException::because('missing_rate', ['currency' => $supplier->currency, 'supplier' => $supplier->name]);
        }

        $order = new PurchaseOrder([
            'supplier_id' => $supplier->id,
            'warehouse_id' => $warehouse->id,
            'currency' => $supplier->currency,
            'exchange_rate' => (string) $rate,
            'ordered_on' => $today->toDateString(),
            'expected_on' => $supplier->lead_time_days !== null ? $today->copy()->addDays($supplier->lead_time_days)->toDateString() : null,
            'note' => __('purchasing.reorder.note'),
        ]);
        $order->forceFill(['created_by' => $user->id])->save();
        $order->setRelation('supplier', $supplier);
        $order->setRelation('warehouse', $warehouse);

        usort($items, fn (array $a, array $b): int => strcmp($a[0]->sku, $b[0]->sku));

        foreach ($items as [$variant, $quantity]) {
            $order->items()->create([
                'product_variant_id' => $variant->id,
                'quantity' => (string) ($variant->allowsFractions() ? $quantity : $quantity->toScale(0, RoundingMode::Ceiling)),
                // The last price paid to this supplier, else the list cost in its currency.
                'unit_cost' => $lastPrices[$variant->id][$supplier->id][$supplier->currency]
                    ?? (string) $variant->cost->getAmount()->dividedBy($rate, 6, RoundingMode::HalfUp),
                'tax_rate' => $variant->product->taxRate->rate ?? '0',
            ]);
        }

        $order->recalculateTotals();

        return $order;
    }

    /**
     * The latest unit cost of each item on placed (not cancelled) orders, per supplier and currency.
     *
     * @param  list<int>  $variantIds
     * @return array<int, array<int, array<string, string>>> variant id => supplier id => currency => unit cost
     */
    private function lastPrices(array $variantIds): array
    {
        $lines = fn () => PurchaseOrderItem::query()
            ->join('purchase_orders', 'purchase_orders.id', '=', 'purchase_order_items.purchase_order_id')
            ->whereIn('purchase_order_items.product_variant_id', $variantIds)
            ->whereNotIn('purchase_orders.status', [PurchaseOrderStatus::Draft, PurchaseOrderStatus::Cancelled]);

        $latest = $lines()
            ->groupBy('purchase_order_items.product_variant_id', 'purchase_orders.supplier_id', 'purchase_orders.currency')
            ->selectRaw('max(purchase_order_items.id)');

        $prices = [];

        $lines()
            ->whereIn('purchase_order_items.id', $latest)
            ->select(['purchase_order_items.product_variant_id', 'purchase_order_items.unit_cost', 'purchase_orders.supplier_id', 'purchase_orders.currency'])
            ->get()
            ->each(function (PurchaseOrderItem $item) use (&$prices): void {
                $prices[$item->product_variant_id][(int) $item->getAttribute('supplier_id')][(string) $item->getAttribute('currency')] = (string) $item->unit_cost;
            });

        return $prices;
    }
}

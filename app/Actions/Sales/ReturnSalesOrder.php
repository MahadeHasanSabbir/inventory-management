<?php

namespace App\Actions\Sales;

use App\Enums\DeliveryStatus;
use App\Enums\StockMovementType;
use App\Enums\TrackingMode;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\SalesOrderItemAllocation;
use App\Models\SalesReturn;
use App\Models\SerialNumber;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Inventory\StockService;
use App\Support\Inventory\Quantity;
use App\Support\Tenancy\CurrentCompany;
use Brick\Math\BigDecimal;
use Brick\Money\Money;
use Illuminate\Support\Facades\DB;

/**
 * Takes back goods from a shipped order: each line goes back into stock (at
 * the cost it shipped at, into the lot it came from) or is written off, and
 * the customer is credited its share of the line with tax. The credit lowers
 * what the order owes; money already paid beyond that is refunded separately.
 * An online order is returned once all of its goods are.
 */
final class ReturnSalesOrder
{
    public function __construct(private readonly StockService $stock) {}

    /**
     * @param  array{warehouse_id?: int|string|null, returned_on?: string|null, note?: string|null}  $details
     * @param  list<array{sales_order_item_id: int|string, quantity?: string|int|null, batch_id?: int|string|null, serials?: array<int, string>|null, restock?: bool|null}>  $lines
     */
    public function __invoke(SalesOrder $order, User $user, array $details, array $lines): SalesReturn
    {
        return DB::transaction(function () use ($order, $user, $details, $lines): SalesReturn {
            $order = SalesOrder::query()->with('warehouse')->lockForUpdate()->findOrFail($order->id);

            if (! $order->status->isFulfilled()) {
                throw SalesException::because('not_shipped');
            }

            $items = $order->items()->with(['variant.product.unit', 'allocations.batch', 'allocations.serialNumber'])->get()->keyBy('id')->all();
            $returned = $this->parse($lines, $items);

            if ($returned === []) {
                throw SalesException::because('nothing_returned');
            }

            $this->checkReturnable($returned);

            $warehouse = filled($details['warehouse_id'] ?? null)
                ? Warehouse::query()->findOrFail($details['warehouse_id'])
                : $order->warehouse;

            $return = SalesReturn::query()->forceCreate([
                'sales_order_id' => $order->id,
                'warehouse_id' => $warehouse->id,
                'returned_on' => $details['returned_on'] ?? app(CurrentCompany::class)->require()->today()->toDateString(),
                'note' => filled($details['note'] ?? null) ? $details['note'] : null,
                'currency' => $order->currency,
                'created_by' => $user->id,
            ]);

            $this->stock->lockVariants(array_map(fn (array $line): int => $line['item']->product_variant_id, $returned));
            $credit = BigDecimal::zero();

            foreach ($returned as $line) {
                $item = $line['item'];
                $allocations = $this->allocationsFor($item, $line);
                $batch = $allocations[0]->batch ?? null;
                $unitCost = $item->unit_cost ?? '0';
                $restock = $line['restock'] && $item->variant->product->track_stock;

                if ($restock) {
                    $this->stock->receive(
                        $item->variant, $warehouse, $line['quantity'], StockMovementType::SaleReturn,
                        unitCost: $unitCost,
                        batch: $batch,
                        serials: $line['serials'],
                        reference: $return,
                        note: $order->number,
                    );
                } elseif ($line['serials'] !== []) {
                    $this->stock->writeOffReturned($item->variant, $line['serials']);
                }

                $this->consume($allocations, $line['quantity']);

                $lineCredit = $item->creditFor($line['quantity']);
                $credit = $credit->plus($lineCredit);

                $return->items()->create([
                    'sales_order_item_id' => $item->id,
                    'product_variant_id' => $item->product_variant_id,
                    'batch_id' => $batch?->id,
                    'quantity' => (string) $line['quantity'],
                    'restock' => $restock,
                    'unit_cost' => $unitCost,
                    'credit' => Money::of($lineCredit, $order->currency)->getMinorAmount()->toInt(),
                    'serials' => $line['serials'] === [] ? null : $line['serials'],
                ]);

                $item->returned_quantity = (string) BigDecimal::of($item->returned_quantity)->plus($line['quantity'])->toScale(Quantity::SCALE);
                $item->save();
            }

            $return->credit_total = Money::of($credit, $order->currency);
            $return->base_credit_total = $order->toBase($return->credit_total);
            $return->save();

            $order->returned_total = $order->returned_total->plus($return->credit_total);
            $order->save();

            $delivery = $order->shopDelivery();

            if ($delivery !== null && collect($items)->every(fn (SalesOrderItem $item): bool => $item->id === $delivery->sales_order_item_id || $item->returnable()->isZero())) {
                $delivery->moveTo(DeliveryStatus::Returned);
                $delivery->save();
            }

            return $return;
        });
    }

    /**
     * Lines with something returned, quantities parsed.
     *
     * @param  list<array<string, mixed>>  $lines
     * @param  array<int, SalesOrderItem>  $items
     * @return list<array{item: SalesOrderItem, quantity: BigDecimal, batch_id: int|null, serials: list<string>, restock: bool}>
     */
    private function parse(array $lines, array $items): array
    {
        $parsed = [];

        foreach ($lines as $line) {
            $item = $items[(int) ($line['sales_order_item_id'] ?? 0)] ?? throw SalesException::because('item_not_on_order');
            $serialTracked = $item->variant->product->tracking_mode === TrackingMode::Serial;

            $serials = SerialNumber::normaliseList($line['serials'] ?? []);

            // Serial items: one unit per serial.
            $quantity = $serialTracked ? count($serials) : ($line['quantity'] ?? null);
            $quantity = Quantity::parse(blank($quantity) ? 0 : $quantity, allowZero: true);

            if ($quantity->isZero()) {
                continue;
            }

            $parsed[] = [
                'item' => $item,
                'quantity' => $quantity,
                'batch_id' => filled($line['batch_id'] ?? null) ? (int) $line['batch_id'] : null,
                'serials' => $serials,
                'restock' => (bool) ($line['restock'] ?? true),
            ];
        }

        return $parsed;
    }

    /**
     * @param  list<array{item: SalesOrderItem, quantity: BigDecimal}>  $returned
     */
    private function checkReturnable(array $returned): void
    {
        $totals = [];

        foreach ($returned as $line) {
            $id = $line['item']->id;
            $totals[$id] = [$line['item'], ($totals[$id][1] ?? BigDecimal::zero())->plus($line['quantity'])];
        }

        foreach ($totals as [$item, $quantity]) {
            if ($quantity->isGreaterThan($item->returnable())) {
                throw SalesException::because('returned_too_much', [
                    'item' => $item->variant->displayName(),
                    'returnable' => Quantity::format((string) $item->returnable()),
                ]);
            }
        }
    }

    /**
     * The shipped parts the line comes back against: the serials' own units,
     * or what went out of the lot (the only lot, when one is not named).
     * Unstocked items shipped no parts.
     *
     * @param  array{quantity: BigDecimal, batch_id: int|null, serials: list<string>}  $line
     * @return list<SalesOrderItemAllocation>
     */
    private function allocationsFor(SalesOrderItem $item, array $line): array
    {
        if ($item->allocations->isEmpty()) {
            return [];
        }

        $open = $item->openAllocations();

        if ($item->variant->product->tracking_mode === TrackingMode::Serial) {
            return array_map(function (string $serial) use ($open, $item): SalesOrderItemAllocation {
                return $open->first(fn (SalesOrderItemAllocation $allocation): bool => $allocation->serialNumber?->serial === $serial)
                    ?? throw SalesException::because('serial_not_on_order', ['serial' => $serial, 'item' => $item->variant->displayName()]);
            }, $line['serials']);
        }

        $batchIds = $open->pluck('batch_id')->unique()->values();
        $batchId = $line['batch_id'] ?? ($batchIds->count() === 1 ? $batchIds->first() : throw SalesException::because('batch_required', ['item' => $item->variant->displayName()]));

        $fromBatch = $open->where('batch_id', $batchId)->values();
        $available = $fromBatch->reduce(fn (BigDecimal $sum, SalesOrderItemAllocation $allocation): BigDecimal => $sum->plus($allocation->returnable()), BigDecimal::zero());

        if ($line['quantity']->isGreaterThan($available)) {
            throw SalesException::because('returned_too_much', [
                'item' => $item->variant->displayName(),
                'returnable' => Quantity::format((string) $available),
            ]);
        }

        return $fromBatch->all();
    }

    /**
     * Mark the quantity as returned against the shipped parts, in order.
     *
     * @param  list<SalesOrderItemAllocation>  $allocations
     */
    private function consume(array $allocations, BigDecimal $quantity): void
    {
        $remaining = $quantity;

        foreach ($allocations as $allocation) {
            if ($remaining->isZero()) {
                break;
            }

            $take = BigDecimal::min($allocation->returnable(), $remaining);
            $allocation->returned_quantity = (string) BigDecimal::of($allocation->returned_quantity)->plus($take)->toScale(Quantity::SCALE);
            $allocation->save();
            $remaining = $remaining->minus($take);
        }
    }
}

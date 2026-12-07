<?php

namespace App\Actions\Purchasing;

use App\Enums\PurchaseOrderStatus;
use App\Enums\StockMovementType;
use App\Enums\TrackingMode;
use App\Models\Batch;
use App\Models\GoodsReceipt;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\SerialNumber;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Inventory\StockService;
use App\Support\Inventory\Quantity;
use App\Support\Tenancy\CurrentCompany;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

/**
 * Records goods arriving against an ordered purchase order: one goods receipt,
 * stock put into the warehouse at the landed cost (the line's unit cost before
 * tax, converted at the order's exchange rate), lots created for batch items
 * and serials for serial items. All lines go in, or none do.
 *
 * One order line may arrive as several receipt lines, e.g. in two lots.
 */
final class ReceivePurchaseOrder
{
    public function __construct(private readonly StockService $stock) {}

    /**
     * @param  array{warehouse_id?: int|string|null, received_on?: string|null, supplier_reference?: string|null, note?: string|null}  $details
     * @param  list<array{purchase_order_item_id: int|string, quantity?: string|int|null, lot_number?: string|null, manufactured_on?: string|null, expires_on?: string|null, serials?: array<int, string>|null}>  $lines
     */
    public function __invoke(PurchaseOrder $order, User $user, array $details, array $lines): GoodsReceipt
    {
        return DB::transaction(function () use ($order, $user, $details, $lines): GoodsReceipt {
            $order = PurchaseOrder::query()->lockForUpdate()->findOrFail($order->id);

            if (! $order->status->isOpen()) {
                throw PurchasingException::because('not_open');
            }

            $items = $order->items()->with('variant.product')->get()->keyBy('id');
            $byId = $items->all();
            $received = $this->parse($lines, $byId);

            if ($received === []) {
                throw PurchasingException::because('nothing_received');
            }

            $this->checkOutstanding($received, $byId);

            $warehouse = filled($details['warehouse_id'] ?? null)
                ? Warehouse::query()->findOrFail($details['warehouse_id'])
                : $order->warehouse;

            $receipt = GoodsReceipt::query()->forceCreate([
                'purchase_order_id' => $order->id,
                'warehouse_id' => $warehouse->id,
                'received_on' => $details['received_on'] ?? app(CurrentCompany::class)->require()->today()->toDateString(),
                'supplier_reference' => filled($details['supplier_reference'] ?? null) ? trim((string) $details['supplier_reference']) : null,
                'note' => filled($details['note'] ?? null) ? $details['note'] : null,
                'created_by' => $user->id,
            ]);

            $this->stock->lockVariants(array_map(fn (array $line): int => $line['item']->product_variant_id, $received));

            foreach ($received as $line) {
                $item = $line['item'];
                $batch = $this->batchFor($item, $line);
                $unitCost = $order->toBaseCost($item->unit_cost);

                $this->stock->receive(
                    $item->variant, $warehouse, $line['quantity'], StockMovementType::Purchase,
                    unitCost: $unitCost,
                    batch: $batch,
                    serials: $line['serials'],
                    reference: $receipt,
                    note: $order->number,
                );

                $receipt->items()->create([
                    'purchase_order_item_id' => $item->id,
                    'product_variant_id' => $item->product_variant_id,
                    'batch_id' => $batch?->id,
                    'quantity' => (string) $line['quantity'],
                    'unit_cost' => (string) $unitCost,
                    'serials' => $line['serials'] === [] ? null : $line['serials'],
                ]);

                $item->received_quantity = (string) BigDecimal::of($item->received_quantity)->plus($line['quantity'])->toScale(Quantity::SCALE);
                $item->save();
            }

            $order->forceFill([
                'status' => $items->every(fn (PurchaseOrderItem $item): bool => $item->outstanding()->isZero())
                    ? PurchaseOrderStatus::Received
                    : PurchaseOrderStatus::PartiallyReceived,
            ])->save();

            return $receipt;
        });
    }

    /**
     * Lines with something received, quantities parsed. Serial items count
     * their serials when no quantity is given.
     *
     * @param  list<array<string, mixed>>  $lines
     * @param  array<int, PurchaseOrderItem>  $items
     * @return list<array{item: PurchaseOrderItem, quantity: BigDecimal, lot_number: string|null, manufactured_on: string|null, expires_on: string|null, serials: list<string>}>
     */
    private function parse(array $lines, array $items): array
    {
        $parsed = [];

        foreach ($lines as $line) {
            $item = $items[(int) ($line['purchase_order_item_id'] ?? 0)] ?? throw PurchasingException::because('item_not_on_order');

            $serials = array_values(array_filter(
                array_map(fn ($serial): string => SerialNumber::normalise((string) $serial), (array) ($line['serials'] ?? [])),
                fn (string $serial): bool => $serial !== '',
            ));

            $quantity = $line['quantity'] ?? null;

            if (blank($quantity) && $item->variant->product->tracking_mode === TrackingMode::Serial) {
                $quantity = count($serials);
            }

            $quantity = Quantity::parse(blank($quantity) ? 0 : $quantity, allowZero: true);

            if ($quantity->isZero() && $serials === []) {
                continue;
            }

            $parsed[] = [
                'item' => $item,
                'quantity' => $quantity,
                'lot_number' => filled($line['lot_number'] ?? null) ? trim((string) $line['lot_number']) : null,
                'manufactured_on' => filled($line['manufactured_on'] ?? null) ? (string) $line['manufactured_on'] : null,
                'expires_on' => filled($line['expires_on'] ?? null) ? (string) $line['expires_on'] : null,
                'serials' => $serials,
            ];
        }

        return $parsed;
    }

    /**
     * @param  list<array{item: PurchaseOrderItem, quantity: BigDecimal}>  $received
     * @param  array<int, PurchaseOrderItem>  $items
     */
    private function checkOutstanding(array $received, array $items): void
    {
        $totals = [];

        foreach ($received as $line) {
            $id = $line['item']->id;
            $totals[$id] = ($totals[$id] ?? BigDecimal::zero())->plus($line['quantity']);
        }

        foreach ($totals as $id => $quantity) {
            $item = $items[$id];

            if ($quantity->isGreaterThan($item->outstanding())) {
                throw PurchasingException::because('received_too_much', [
                    'item' => $item->variant->displayName(),
                    'outstanding' => Quantity::format((string) $item->outstanding()),
                ]);
            }
        }
    }

    /**
     * The lot for a batch item: an existing lot of the same number, or a new one.
     *
     * @param  array{lot_number: string|null, manufactured_on: string|null, expires_on: string|null}  $line
     */
    private function batchFor(PurchaseOrderItem $item, array $line): ?Batch
    {
        if ($item->variant->product->tracking_mode !== TrackingMode::Batch || $line['lot_number'] === null) {
            return null; // StockService asks for a lot when one is needed.
        }

        return Batch::forLot($item->product_variant_id, $line['lot_number'], $line['manufactured_on'], $line['expires_on']);
    }
}

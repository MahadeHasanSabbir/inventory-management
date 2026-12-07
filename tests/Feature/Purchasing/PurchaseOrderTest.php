<?php

use App\Actions\Purchasing\CancelPurchaseOrder;
use App\Actions\Purchasing\ClosePurchaseOrder;
use App\Actions\Purchasing\PlacePurchaseOrder;
use App\Actions\Purchasing\PurchasingException;
use App\Actions\Purchasing\ReceivePurchaseOrder;
use App\Enums\CompanyRole;
use App\Enums\PurchaseOrderStatus;
use App\Enums\SerialStatus;
use App\Enums\StockMovementType;
use App\Enums\TrackingMode;
use App\Models\Batch;
use App\Models\Company;
use App\Models\GoodsReceipt;
use App\Models\ProductVariant;
use App\Models\PurchaseOrder;
use App\Models\SerialNumber;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\Warehouse;
use App\Services\Inventory\StockException;
use App\Services\Inventory\StockService;

beforeEach(function () {
    [$this->company, $this->user] = companyWithMember(CompanyRole::Manager, ['base_currency' => 'BDT']);
    useCompany($this->company);
    $this->actingAs($this->user);
    $this->main = Warehouse::factory()->create(['name' => 'Main']);
    $this->supplier = Supplier::factory()->create();
});

/**
 * A purchase order with the given lines: [variant, quantity, unit cost, tax rate].
 *
 * @param  list<array{0: ProductVariant, 1: string, 2: string, 3?: string}>  $lines
 * @param  array<string, mixed>  $attributes
 */
function purchaseOrder(array $lines, array $attributes = [], bool $place = false): PurchaseOrder
{
    $order = PurchaseOrder::query()->create([
        'supplier_id' => test()->supplier->id,
        'warehouse_id' => test()->main->id,
        'currency' => 'BDT',
        'ordered_on' => today()->toDateString(),
        ...$attributes,
    ]);

    foreach ($lines as $line) {
        $order->items()->create([
            'product_variant_id' => $line[0]->id,
            'quantity' => $line[1],
            'unit_cost' => $line[2],
            'tax_rate' => $line[3] ?? '0',
        ]);
    }

    $order->recalculateTotals();

    if ($place) {
        app(PlacePurchaseOrder::class)($order, test()->user);
    }

    return $order->fresh();
}

function receiveGoods(PurchaseOrder $order, array $lines, array $details = []): GoodsReceipt
{
    return app(ReceivePurchaseOrder::class)($order, test()->user, $details, $lines);
}

it('numbers orders and totals them line by line, rounded to the currency', function () {
    $tea = stockItem();
    $sugar = stockItem(decimal: true);

    $order = purchaseOrder([
        [$tea, '3', '33.333', '15'],      // 100.00 (99.999 rounded) + 15.00 tax
        [$sugar, '2.5', '10.10', '5'],    // 25.25 + 1.26 tax (1.2625)
    ]);

    expect($order->number)->toBe('PO-000001')
        ->and($order->status)->toBe(PurchaseOrderStatus::Draft)
        ->and($order->created_by)->toBe($this->user->id)
        ->and((string) $order->subtotal->getAmount())->toBe('125.25')
        ->and((string) $order->tax_total->getAmount())->toBe('16.26')
        ->and((string) $order->total->getAmount())->toBe('141.51')
        ->and((string) $order->base_total->getAmount())->toBe('141.51')
        ->and($order->exchange_rate)->toBe('1.0000000000');

    $order->items()->first()->delete();
    $order->recalculateTotals();

    expect((string) $order->fresh()->total->getAmount())->toBe('26.51');
});

it('converts the total of a foreign-currency order into the base currency', function () {
    $phone = stockItem();

    $order = purchaseOrder([[$phone, '4', '118.50']], ['currency' => 'USD', 'exchange_rate' => '122.5']);

    expect((string) $order->total->getAmount())->toBe('474.00')
        ->and($order->total->getCurrency()->getCurrencyCode())->toBe('USD')
        ->and((string) $order->base_total->getAmount())->toBe('58065.00')
        ->and($order->base_total->getCurrency()->getCurrencyCode())->toBe('BDT');

    // Changing the rate or currency of a draft follows through to the totals.
    $order->update(['exchange_rate' => '120']);
    expect((string) $order->fresh()->base_total->getAmount())->toBe('56880.00');

    $order->update(['currency' => 'JPY', 'exchange_rate' => '0.8']);
    expect((string) $order->fresh()->total->getAmount())->toBe('474')
        ->and((string) $order->fresh()->base_total->getAmount())->toBe('379.20');
});

it('places a draft and then fixes its lines, currency and rate', function () {
    $tea = stockItem();
    $order = purchaseOrder([[$tea, '10', '80']], ['currency' => 'USD', 'exchange_rate' => '122']);

    app(PlacePurchaseOrder::class)($order, $this->user);
    $order->refresh();

    $item = $order->items()->sole();

    expect($order->status)->toBe(PurchaseOrderStatus::Ordered)
        ->and($order->ordered_by)->toBe($this->user->id)
        ->and($order->ordered_at)->not->toBeNull()
        ->and(fn () => $item->update(['quantity' => '11']))->toThrow(PurchasingException::class)
        ->and(fn () => $item->delete())->toThrow(PurchasingException::class)
        ->and(fn () => $order->update(['exchange_rate' => '130']))->toThrow(PurchasingException::class)
        ->and(fn () => $order->items()->create(['product_variant_id' => $tea->id, 'quantity' => '1', 'unit_cost' => '1']))->toThrow(PurchasingException::class)
        ->and(fn () => app(PlacePurchaseOrder::class)($order, $this->user))->toThrow(PurchasingException::class);

    // Notes and dates may still be updated.
    $order->fresh()->update(['expected_on' => today()->addWeek()->toDateString(), 'note' => 'Call before delivery']);
    expect($order->fresh()->note)->toBe('Call before delivery');
});

it('does not place an empty order or one to an inactive supplier', function () {
    $empty = purchaseOrder([]);

    expect(fn () => app(PlacePurchaseOrder::class)($empty, $this->user))
        ->toThrow(PurchasingException::class, __('purchasing.errors.no_items'));

    $this->supplier->update(['is_active' => false]);
    $order = purchaseOrder([[stockItem(), '1', '10']]);

    expect(fn () => app(PlacePurchaseOrder::class)($order, $this->user))
        ->toThrow(PurchasingException::class, __('purchasing.errors.supplier_inactive', ['supplier' => $this->supplier->name]));
});

it('receives in parts at the landed cost converted at the order rate', function () {
    $phone = stockItem(variant: ['cost' => '10000']);
    $order = purchaseOrder([[$phone, '10', '118.50', '15']], ['currency' => 'USD', 'exchange_rate' => '122'], place: true);
    $item = $order->items()->sole();

    $first = receiveGoods($order, [['purchase_order_item_id' => $item->id, 'quantity' => '4']], ['supplier_reference' => 'DN-1']);

    expect($first->number)->toBe('GRN-000001')
        ->and($first->supplier_reference)->toBe('DN-1')
        ->and($first->warehouse_id)->toBe($this->main->id)
        ->and($order->fresh()->status)->toBe(PurchaseOrderStatus::PartiallyReceived)
        ->and($item->fresh()->received_quantity)->toBe('4.000')
        ->and(levelOf($phone, $this->main))->toBe('4.000')
        // 118.50 USD × 122, before tax.
        ->and($phone->fresh()->avg_cost)->toBe('14457.000000')
        ->and($first->items()->sole()->unit_cost)->toBe('14457.000000');

    $movement = StockMovement::query()->sole();

    expect($movement->type)->toBe(StockMovementType::Purchase)
        ->and($movement->reference_type)->toBe($first->getMorphClass())
        ->and($movement->reference_id)->toBe($first->id)
        ->and($movement->note)->toBe($order->number);

    receiveGoods($order, [['purchase_order_item_id' => $item->id, 'quantity' => '6']]);

    expect($order->fresh()->status)->toBe(PurchaseOrderStatus::Received)
        ->and(levelOf($phone, $this->main))->toBe('10.000')
        ->and(GoodsReceipt::query()->count())->toBe(2)
        ->and(fn () => receiveGoods($order, [['purchase_order_item_id' => $item->id, 'quantity' => '1']]))
        ->toThrow(PurchasingException::class, __('purchasing.errors.not_open'));
});

it('blends the purchase cost into the average cost of stock already held', function () {
    $tea = stockItem();
    app(StockService::class)->receive($tea, $this->main, 10, StockMovementType::Adjustment, unitCost: '80');

    $order = purchaseOrder([[$tea, '10', '100']], place: true);
    receiveGoods($order, [['purchase_order_item_id' => $order->items()->sole()->id, 'quantity' => '10']]);

    expect($tea->fresh()->avg_cost)->toBe('90.000000');
});

it('receives a batch item in two lots, reusing a lot that already exists', function () {
    $rice = stockItem(TrackingMode::Batch);
    $existing = Batch::factory()->for($rice, 'variant')->create(['lot_number' => 'LOT-A', 'expires_on' => '2027-01-31']);
    $order = purchaseOrder([[$rice, '50', '120']], place: true);
    $item = $order->items()->sole();

    receiveGoods($order, [
        ['purchase_order_item_id' => $item->id, 'quantity' => '20', 'lot_number' => 'LOT-A', 'expires_on' => '2030-01-01'],
        ['purchase_order_item_id' => $item->id, 'quantity' => '30', 'lot_number' => ' LOT-B ', 'manufactured_on' => '2026-11-01', 'expires_on' => '2027-11-01'],
    ]);

    $new = Batch::query()->where('lot_number', 'LOT-B')->sole();

    expect(Batch::query()->count())->toBe(2)
        ->and($existing->fresh()->expires_on->toDateString())->toBe('2027-01-31')
        ->and($new->manufactured_on->toDateString())->toBe('2026-11-01')
        ->and($new->expires_on->toDateString())->toBe('2027-11-01')
        ->and(levelOf($rice, $this->main, $existing))->toBe('20.000')
        ->and(levelOf($rice, $this->main, $new))->toBe('30.000')
        ->and($order->fresh()->status)->toBe(PurchaseOrderStatus::Received);
});

it('needs a lot number for batch items', function () {
    $rice = stockItem(TrackingMode::Batch);
    $order = purchaseOrder([[$rice, '5', '120']], place: true);

    expect(fn () => receiveGoods($order, [['purchase_order_item_id' => $order->items()->sole()->id, 'quantity' => '5']]))
        ->toThrow(StockException::class);

    expect(GoodsReceipt::query()->count())->toBe(0);
});

it('receives serial items by their serial numbers', function () {
    $phone = stockItem(TrackingMode::Serial);
    $order = purchaseOrder([[$phone, '3', '15000']], place: true);
    $item = $order->items()->sole();

    $receipt = receiveGoods($order, [['purchase_order_item_id' => $item->id, 'serials' => ['IMEI-1', ' IMEI-2 ', '']]]);

    expect(SerialNumber::query()->orderBy('serial')->pluck('serial')->all())->toBe(['IMEI-1', 'IMEI-2'])
        ->and(SerialNumber::query()->pluck('status')->unique()->all())->toBe([SerialStatus::InStock])
        ->and($receipt->items()->sole()->serials)->toBe(['IMEI-1', 'IMEI-2'])
        ->and($item->fresh()->received_quantity)->toBe('2.000')
        ->and($order->fresh()->status)->toBe(PurchaseOrderStatus::PartiallyReceived);
});

it('receives nothing when one line fails', function () {
    $tea = stockItem();
    $phone = stockItem(TrackingMode::Serial);
    $order = purchaseOrder([[$tea, '5', '80'], [$phone, '2', '15000']], place: true);
    [$teaItem, $phoneItem] = $order->items()->orderBy('id')->get()->all();

    expect(fn () => receiveGoods($order, [
        ['purchase_order_item_id' => $teaItem->id, 'quantity' => '5'],
        // Two units, one serial number.
        ['purchase_order_item_id' => $phoneItem->id, 'quantity' => '2', 'serials' => ['IMEI-1']],
    ]))->toThrow(StockException::class);

    expect(GoodsReceipt::query()->count())->toBe(0)
        ->and(levelOf($tea, $this->main))->toBe('0.000')
        ->and($teaItem->fresh()->received_quantity)->toBe('0.000')
        ->and($order->fresh()->status)->toBe(PurchaseOrderStatus::Ordered);
});

it('refuses to receive more than is still to come, or nothing at all', function () {
    $tea = stockItem();
    $order = purchaseOrder([[$tea, '5', '80']], place: true);
    $item = $order->items()->sole();

    receiveGoods($order, [['purchase_order_item_id' => $item->id, 'quantity' => '3']]);

    expect(fn () => receiveGoods($order, [
        ['purchase_order_item_id' => $item->id, 'quantity' => '1'],
        ['purchase_order_item_id' => $item->id, 'quantity' => '2'],
    ]))->toThrow(PurchasingException::class, __('purchasing.errors.received_too_much', ['item' => $tea->displayName(), 'outstanding' => '2']))
        ->and(fn () => receiveGoods($order, [['purchase_order_item_id' => $item->id, 'quantity' => '0']]))
        ->toThrow(PurchasingException::class, __('purchasing.errors.nothing_received'))
        ->and(fn () => receiveGoods($order, [['purchase_order_item_id' => 999999, 'quantity' => '1']]))
        ->toThrow(PurchasingException::class, __('purchasing.errors.item_not_on_order'));
});

it('does not receive against a draft', function () {
    $order = purchaseOrder([[stockItem(), '5', '80']]);

    expect(fn () => receiveGoods($order, [['purchase_order_item_id' => $order->items()->sole()->id, 'quantity' => '1']]))
        ->toThrow(PurchasingException::class, __('purchasing.errors.not_open'));
});

it('receives into another warehouse when asked', function () {
    $tea = stockItem();
    $shop = Warehouse::factory()->create();
    $order = purchaseOrder([[$tea, '5', '80']], place: true);

    $receipt = receiveGoods($order, [['purchase_order_item_id' => $order->items()->sole()->id, 'quantity' => '5']], ['warehouse_id' => $shop->id]);

    expect($receipt->warehouse_id)->toBe($shop->id)
        ->and(levelOf($tea, $shop))->toBe('5.000')
        ->and(levelOf($tea, $this->main))->toBe('0.000');
});

it('cancels orders with nothing received and closes partly received ones', function () {
    $tea = stockItem();

    $draft = purchaseOrder([[$tea, '5', '80']]);
    app(CancelPurchaseOrder::class)($draft, $this->user);
    expect($draft->fresh()->status)->toBe(PurchaseOrderStatus::Cancelled);

    $placed = purchaseOrder([[$tea, '5', '80']], place: true);
    receiveGoods($placed, [['purchase_order_item_id' => $placed->items()->sole()->id, 'quantity' => '2']]);

    expect(fn () => app(CancelPurchaseOrder::class)($placed, $this->user))
        ->toThrow(PurchasingException::class, __('purchasing.errors.cannot_cancel'));

    app(ClosePurchaseOrder::class)($placed, $this->user);

    expect($placed->fresh()->status)->toBe(PurchaseOrderStatus::Closed)
        ->and($placed->fresh()->closed_by)->toBe($this->user->id)
        ->and(levelOf($tea, $this->main))->toBe('2.000')
        ->and(fn () => receiveGoods($placed, [['purchase_order_item_id' => $placed->items()->sole()->id, 'quantity' => '1']]))
        ->toThrow(PurchasingException::class)
        ->and(fn () => app(ClosePurchaseOrder::class)($draft, $this->user))
        ->toThrow(PurchasingException::class, __('purchasing.errors.cannot_close'));
});

it('keeps purchase orders and suppliers inside their company', function () {
    $order = purchaseOrder([[stockItem(), '5', '80']]);

    useCompany(Company::factory()->create());

    expect(PurchaseOrder::query()->find($order->id))->toBeNull()
        ->and(Supplier::query()->count())->toBe(0);
});

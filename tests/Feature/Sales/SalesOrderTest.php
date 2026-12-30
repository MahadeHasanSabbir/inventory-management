<?php

use App\Actions\Sales\CancelSalesOrder;
use App\Actions\Sales\ConfirmSalesOrder;
use App\Actions\Sales\FulfilSalesOrder;
use App\Actions\Sales\RecordSalesPayment;
use App\Actions\Sales\ReturnSalesOrder;
use App\Actions\Sales\SalesException;
use App\Enums\CompanyRole;
use App\Enums\PaymentKind;
use App\Enums\PaymentStatus;
use App\Enums\SalesOrderStatus;
use App\Enums\SerialStatus;
use App\Enums\StockMovementType;
use App\Enums\TrackingMode;
use App\Models\Batch;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\SalesOrder;
use App\Models\SalesReturn;
use App\Models\SerialNumber;
use App\Models\StockLevel;
use App\Models\StockMovement;
use App\Models\Warehouse;
use App\Services\Inventory\StockException;
use App\Services\Inventory\StockService;
use Illuminate\Support\Carbon;

beforeEach(function () {
    [$this->company, $this->user] = companyWithMember(CompanyRole::Manager, ['base_currency' => 'BDT']);
    useCompany($this->company);
    $this->actingAs($this->user);
    $this->main = Warehouse::factory()->create(['name' => 'Main']);
    $this->customer = Customer::factory()->terms(15)->create(['name' => 'Rahim Store']);
    $this->stock = app(StockService::class);
});

/**
 * A sales order with the given lines: [variant, quantity, unit price, discount %, tax %, batch].
 *
 * @param  list<array{0: ProductVariant, 1: string, 2: string, 3?: string, 4?: string, 5?: Batch|null}>  $lines
 * @param  array<string, mixed>  $attributes
 */
function salesOrder(array $lines, array $attributes = [], bool $confirm = false): SalesOrder
{
    $order = SalesOrder::query()->create([
        'customer_id' => test()->customer->id,
        'warehouse_id' => test()->main->id,
        'currency' => 'BDT',
        'ordered_on' => today()->toDateString(),
        ...$attributes,
    ]);

    foreach ($lines as $line) {
        $order->items()->create([
            'product_variant_id' => $line[0]->id,
            'quantity' => $line[1],
            'unit_price' => $line[2],
            'discount_rate' => $line[3] ?? '0',
            'tax_rate' => $line[4] ?? '0',
            'batch_id' => ($line[5] ?? null)?->id,
        ]);
    }

    $order->recalculateTotals();

    if ($confirm) {
        app(ConfirmSalesOrder::class)($order, test()->user);
    }

    return $order->fresh();
}

function fulfil(SalesOrder $order, array $serials = []): Invoice
{
    return app(FulfilSalesOrder::class)($order, test()->user, $serials);
}

function pay(SalesOrder $order, string $amount, PaymentKind $kind = PaymentKind::Payment): void
{
    app(RecordSalesPayment::class)($order, test()->user, $kind, ['amount' => $amount, 'method' => 'cash']);
}

function returnGoods(SalesOrder $order, array $lines, array $details = []): SalesReturn
{
    return app(ReturnSalesOrder::class)($order, test()->user, $details, $lines);
}

function stockIn(ProductVariant $variant, string $quantity, string $cost = '100', ?Batch $batch = null, array $serials = []): void
{
    test()->stock->receive($variant, test()->main, $quantity, StockMovementType::Purchase, unitCost: $cost, batch: $batch, serials: $serials);
}

function availableOf(ProductVariant $variant): string
{
    return (string) StockLevel::query()->where('product_variant_id', $variant->id)->sum('available');
}

it('numbers orders and totals them line by line, with discount before tax', function () {
    $tea = stockItem();
    $sugar = stockItem(decimal: true);

    $order = salesOrder([
        [$tea, '3', '33.333', '10', '15'],   // gross 100.00, discount 10.00, net 90.00, tax 13.50
        [$sugar, '2.5', '10.10', '0', '5'],  // gross 25.25, tax 1.26 (1.2625)
    ]);

    expect($order->number)->toBe('SO-000001')
        ->and((string) $order->subtotal->getAmount())->toBe('125.25')
        ->and((string) $order->discount_total->getAmount())->toBe('10.00')
        ->and((string) $order->tax_total->getAmount())->toBe('14.76')
        ->and((string) $order->total->getAmount())->toBe('130.01')
        ->and((string) $order->base_total->getAmount())->toBe('130.01')
        ->and($order->payment_status)->toBe(PaymentStatus::Unpaid);
});

it('keeps foreign-currency orders in their currency with a base-currency total', function () {
    $phone = stockItem();

    $order = salesOrder([[$phone, '2', '150.25']], ['currency' => 'usd', 'exchange_rate' => '122.5']);

    expect($order->currency)->toBe('USD')
        ->and((string) $order->total->getAmount())->toBe('300.50')
        ->and($order->base_total->getCurrency()->getCurrencyCode())->toBe('BDT')
        ->and((string) $order->base_total->getAmount())->toBe('36811.25');
});

it('reserves stock on confirming and fixes the order', function () {
    $tea = stockItem();
    stockIn($tea, '10');

    $order = salesOrder([[$tea, '4', '150']], confirm: true);

    expect($order->status)->toBe(SalesOrderStatus::Confirmed)
        ->and($order->confirmed_by)->toBe($this->user->id)
        ->and(availableOf($tea))->toEqual('6.000')
        ->and(fn () => $order->items()->first()->update(['quantity' => '5']))->toThrow(SalesException::class)
        ->and(fn () => $order->update(['currency' => 'USD']))->toThrow(SalesException::class);
});

it('confirms nothing when a line is short', function () {
    $tea = stockItem();
    $rice = stockItem();
    stockIn($tea, '10');
    stockIn($rice, '1');

    $order = salesOrder([[$tea, '4', '150'], [$rice, '2', '80']]);

    expect(fn () => app(ConfirmSalesOrder::class)($order, $this->user))->toThrow(StockException::class);

    expect($order->fresh()->status)->toBe(SalesOrderStatus::Draft)
        ->and(availableOf($tea))->toEqual('10.000');
});

it('refuses to confirm inactive items and customers', function () {
    $tea = stockItem();
    stockIn($tea, '10');
    $order = salesOrder([[$tea, '1', '150']]);

    $tea->update(['is_active' => false]);
    expect(fn () => app(ConfirmSalesOrder::class)($order, $this->user))->toThrow(SalesException::class, 'is no longer sold');

    $tea->update(['is_active' => true]);
    $this->customer->update(['is_active' => false]);
    expect(fn () => app(ConfirmSalesOrder::class)($order, $this->user))->toThrow(SalesException::class, 'Rahim Store is inactive');
});

it('ships the reserved stock at the average cost and issues the invoice', function () {
    Carbon::setTestNow('2026-12-08 10:00');
    $tea = stockItem();
    stockIn($tea, '10', '100');
    stockIn($tea, '10', '120');

    $order = salesOrder([[$tea, '4', '150', '0', '15']], confirm: true);
    $invoice = fulfil($order);
    $order->refresh();

    $item = $order->items()->sole();
    $movement = StockMovement::query()->where('type', StockMovementType::Sale)->sole();

    expect($order->status)->toBe(SalesOrderStatus::Fulfilled)
        ->and($order->payment_status)->toBe(PaymentStatus::Unpaid)
        ->and(levelOf($tea, $this->main))->toBe('16.000')
        ->and(availableOf($tea))->toEqual('16.000')
        ->and($item->unit_cost)->toBe('110.000000')
        ->and($item->allocations()->sole()->quantity)->toBe('4.000')
        ->and($movement->quantity)->toBe('-4.000')
        ->and($movement->reference->is($order))->toBeTrue()
        ->and($invoice->number)->toBe('INV-000001')
        ->and($invoice->issued_on->toDateString())->toBe('2026-12-08')
        ->and($invoice->due_on->toDateString())->toBe('2026-12-23');
});

it('ships lots first-expiry-first-out, or the lot chosen on the line', function () {
    $milk = stockItem(TrackingMode::Batch);
    $soon = Batch::factory()->for($milk, 'variant')->create(['lot_number' => 'SOON', 'expires_on' => today()->addDays(5)]);
    $later = Batch::factory()->for($milk, 'variant')->create(['lot_number' => 'LATER', 'expires_on' => today()->addDays(60)]);
    stockIn($milk, '3', batch: $soon);
    stockIn($milk, '10', batch: $later);

    $fefo = salesOrder([[$milk, '5', '90']], confirm: true);
    fulfil($fefo);

    $chosen = salesOrder([[$milk, '2', '90', '0', '0', $later]], confirm: true);
    fulfil($chosen);

    expect($fefo->items()->sole()->allocations()->orderBy('id')->get()->map(fn ($a) => [$a->batch_id, $a->quantity])->all())
        ->toBe([[$soon->id, '3.000'], [$later->id, '2.000']])
        ->and($chosen->items()->sole()->allocations()->sole()->batch_id)->toBe($later->id)
        ->and(levelOf($milk, $this->main, $soon))->toBe('0.000')
        ->and(levelOf($milk, $this->main, $later))->toBe('6.000');
});

it('ships from another lot when a reserved one expires before shipping', function () {
    Carbon::setTestNow('2026-12-08 10:00');
    $milk = stockItem(TrackingMode::Batch);
    $soon = Batch::factory()->for($milk, 'variant')->create(['lot_number' => 'SOON', 'expires_on' => '2026-12-09']);
    $later = Batch::factory()->for($milk, 'variant')->create(['lot_number' => 'LATER', 'expires_on' => '2027-03-01']);
    stockIn($milk, '5', batch: $soon);
    stockIn($milk, '5', batch: $later);

    $order = salesOrder([[$milk, '2', '90']], confirm: true);

    Carbon::setTestNow('2026-12-11 10:00');
    fulfil($order);

    expect($order->items()->sole()->allocations()->sole()->batch_id)->toBe($later->id)
        ->and(StockLevel::query()->sum('reserved'))->toEqual(0)
        ->and(levelOf($milk, $this->main, $soon))->toBe('5.000');
});

it('ships serial items by serial number', function () {
    $phone = stockItem(TrackingMode::Serial);
    stockIn($phone, '3', '15000', serials: ['IMEI-1', 'IMEI-2', 'IMEI-3']);

    $order = salesOrder([[$phone, '2', '20000']], confirm: true);
    $item = $order->items()->sole();

    expect(fn () => fulfil($order, [$item->id => ['IMEI-1']]))->toThrow(StockException::class);

    fulfil($order, [$item->id => ['IMEI-1', 'IMEI-3']]);

    expect(SerialNumber::query()->orderBy('serial')->pluck('status', 'serial')->all())->toBe([
        'IMEI-1' => SerialStatus::Sold,
        'IMEI-2' => SerialStatus::InStock,
        'IMEI-3' => SerialStatus::Sold,
    ])->and($item->allocations()->count())->toBe(2);
});

it('sells unstocked items without touching stock, at their list cost', function () {
    $delivery = ProductVariant::factory()
        ->for(Product::factory()->state(['track_stock' => false]))
        ->create(['cost' => '40']);

    $order = salesOrder([[$delivery, '1', '60']], confirm: true);
    fulfil($order);

    expect($order->items()->sole()->unit_cost)->toBe('40.000000')
        ->and(StockMovement::query()->count())->toBe(0)
        ->and($order->fresh()->status)->toBe(SalesOrderStatus::Fulfilled);
});

it('takes payments up to what is owed and completes a settled shipped order', function () {
    $tea = stockItem();
    stockIn($tea, '10');
    $order = salesOrder([[$tea, '2', '150']], confirm: true);

    pay($order, '100'); // an advance
    expect($order->fresh()->payment_status)->toBe(PaymentStatus::Partial)
        ->and(fn () => pay($order, '200.01'))->toThrow(SalesException::class, 'more than is owed');

    fulfil($order);
    expect($order->fresh()->status)->toBe(SalesOrderStatus::Fulfilled);

    pay($order, '200');
    $order->refresh();

    expect($order->status)->toBe(SalesOrderStatus::Completed)
        ->and($order->payment_status)->toBe(PaymentStatus::Paid)
        ->and((string) $order->paid_total->getAmount())->toBe('300.00')
        ->and($order->payments()->pluck('number')->all())->toBe(['PAY-000001', 'PAY-000002']);
});

it('refuses payments on drafts and amounts that are not money', function () {
    $tea = stockItem();
    stockIn($tea, '10');
    $draft = salesOrder([[$tea, '2', '150']]);

    expect(fn () => pay($draft, '10'))->toThrow(SalesException::class, 'confirmed or shipped');

    app(ConfirmSalesOrder::class)($draft, $this->user);

    expect(fn () => pay($draft, '0'))->toThrow(SalesException::class, 'above zero')
        ->and(fn () => pay($draft, '1.234'))->toThrow(SalesException::class, 'above zero')
        ->and(fn () => pay($draft, 'abc'))->toThrow(SalesException::class, 'above zero');
});

it('records foreign-currency payments with their base amount', function () {
    $phone = stockItem();
    stockIn($phone, '5');
    $order = salesOrder([[$phone, '1', '100']], ['currency' => 'USD', 'exchange_rate' => '122'], confirm: true);

    pay($order, '40');

    $payment = $order->payments()->sole();
    expect((string) $payment->amount->getAmount())->toBe('40.00')
        ->and($payment->amount->getCurrency()->getCurrencyCode())->toBe('USD')
        ->and((string) $payment->base_amount->getAmount())->toBe('4880.00');
});

it('cancels unshipped orders, releasing their stock, once advances are refunded', function () {
    $tea = stockItem();
    stockIn($tea, '10');
    $order = salesOrder([[$tea, '4', '150']], confirm: true);
    pay($order, '100');

    expect(fn () => app(CancelSalesOrder::class)($order, $this->user))->toThrow(SalesException::class, 'Refund the money');

    pay($order, '100', PaymentKind::Refund);
    app(CancelSalesOrder::class)($order, $this->user);

    expect($order->fresh()->status)->toBe(SalesOrderStatus::Cancelled)
        ->and(availableOf($tea))->toEqual('10.000');

    $shipped = salesOrder([[$tea, '1', '150']], confirm: true);
    fulfil($shipped);

    expect(fn () => app(CancelSalesOrder::class)($shipped, $this->user))->toThrow(SalesException::class, 'Only drafts');
});

it('restocks returns at the cost they shipped at and credits the customer', function () {
    $tea = stockItem();
    stockIn($tea, '10', '100');
    $order = salesOrder([[$tea, '4', '150', '0', '15']], confirm: true); // 690.00 with tax
    fulfil($order);
    pay($order, '690');
    stockIn($tea, '6', '160'); // the average moves on after the sale

    $item = $order->items()->sole();
    $return = returnGoods($order, [['sales_order_item_id' => $item->id, 'quantity' => '1']]);
    $order->refresh();

    $movement = StockMovement::query()->where('type', StockMovementType::SaleReturn)->sole();

    expect($return->number)->toBe('RET-000001')
        ->and((string) $return->credit_total->getAmount())->toBe('172.50')
        ->and($return->items()->sole()->restock)->toBeTrue()
        ->and($movement->unit_cost)->toBe('100.000000')
        ->and($movement->reference->is($return))->toBeTrue()
        ->and(levelOf($tea, $this->main))->toBe('13.000')
        ->and($item->fresh()->returned_quantity)->toBe('1.000')
        ->and((string) $order->returned_total->getAmount())->toBe('172.50')
        ->and($order->payment_status)->toBe(PaymentStatus::RefundDue)
        ->and($order->status)->toBe(SalesOrderStatus::Fulfilled)
        ->and(fn () => returnGoods($order, [['sales_order_item_id' => $item->id, 'quantity' => '4']]))->toThrow(SalesException::class, '3 can come back');

    expect(fn () => pay($order, '172.51', PaymentKind::Refund))->toThrow(SalesException::class, 'more than can be refunded');

    pay($order, '172.50', PaymentKind::Refund);

    expect($order->fresh()->status)->toBe(SalesOrderStatus::Completed);
});

it('writes off damaged returns without restocking them', function () {
    $phone = stockItem(TrackingMode::Serial);
    stockIn($phone, '2', '15000', serials: ['IMEI-1', 'IMEI-2']);
    $order = salesOrder([[$phone, '2', '20000']], confirm: true);
    $item = $order->items()->sole();
    fulfil($order, [$item->id => ['IMEI-1', 'IMEI-2']]);

    expect(fn () => returnGoods($order, [['sales_order_item_id' => $item->id, 'serials' => ['IMEI-9']]]))
        ->toThrow(SalesException::class, 'IMEI-9');

    returnGoods($order, [
        ['sales_order_item_id' => $item->id, 'serials' => ['IMEI-1'], 'restock' => true],
        ['sales_order_item_id' => $item->id, 'serials' => ['IMEI-2'], 'restock' => false],
    ]);

    expect(SerialNumber::query()->orderBy('serial')->pluck('status', 'serial')->all())->toBe([
        'IMEI-1' => SerialStatus::InStock,
        'IMEI-2' => SerialStatus::WrittenOff,
    ])->and(levelOf($phone, $this->main))->toBe('1.000')
        ->and($item->fresh()->returnable())->toEqual('0.000')
        ->and(fn () => returnGoods($order, [['sales_order_item_id' => $item->id, 'serials' => ['IMEI-1']]]))
        ->toThrow(SalesException::class);
});

it('returns batch items into the lot they shipped from', function () {
    $milk = stockItem(TrackingMode::Batch);
    $a = Batch::factory()->for($milk, 'variant')->create(['lot_number' => 'A', 'expires_on' => today()->addDays(5)]);
    $b = Batch::factory()->for($milk, 'variant')->create(['lot_number' => 'B', 'expires_on' => today()->addDays(60)]);
    stockIn($milk, '2', batch: $a);
    stockIn($milk, '5', batch: $b);

    $order = salesOrder([[$milk, '4', '90']], confirm: true);
    fulfil($order);
    $item = $order->items()->sole();

    expect(fn () => returnGoods($order, [['sales_order_item_id' => $item->id, 'quantity' => '1']]))
        ->toThrow(SalesException::class, 'more than one lot')
        ->and(fn () => returnGoods($order, [['sales_order_item_id' => $item->id, 'quantity' => '3', 'batch_id' => $a->id]]))
        ->toThrow(SalesException::class, '2 can come back');

    returnGoods($order, [['sales_order_item_id' => $item->id, 'quantity' => '2', 'batch_id' => $a->id]]);

    expect(levelOf($milk, $this->main, $a))->toBe('2.000')
        ->and(levelOf($milk, $this->main, $b))->toBe('3.000');
});

it('keeps each company\'s sales apart', function () {
    $tea = stockItem();
    stockIn($tea, '5');
    salesOrder([[$tea, '1', '150']]);

    [$other] = companyWithMember();
    useCompany($other);

    expect(SalesOrder::query()->count())->toBe(0)
        ->and(Customer::query()->count())->toBe(0);
});

<?php

use App\Actions\Sales\ConfirmSalesOrder;
use App\Actions\Sales\FulfilSalesOrder;
use App\Actions\Sales\RecordSalesPayment;
use App\Actions\Sales\ReturnSalesOrder;
use App\Enums\CompanyRole;
use App\Enums\PaymentKind;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\SalesOrderStatus;
use App\Enums\SerialStatus;
use App\Enums\StockMovementType;
use App\Enums\TrackingMode;
use App\Filament\App\Resources\Customers\Pages\ManageCustomers;
use App\Filament\App\Resources\Invoices\Pages\ListInvoices;
use App\Filament\App\Resources\SalesOrders\Pages\CreateSalesOrder;
use App\Filament\App\Resources\SalesOrders\Pages\EditSalesOrder;
use App\Filament\App\Resources\SalesOrders\Pages\ReturnGoods;
use App\Filament\App\Resources\SalesOrders\Pages\ViewSalesOrder;
use App\Http\Controllers\InvoicePdfController;
use App\Models\Batch;
use App\Models\Company;
use App\Models\Customer;
use App\Models\ExchangeRate;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\SalesOrder;
use App\Models\SerialNumber;
use App\Models\StockLevel;
use App\Models\TaxRate;
use App\Models\Warehouse;
use App\Services\Inventory\StockService;
use App\Support\Money\MoneyFormatter;
use Brick\Money\Money;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\Repeater;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

beforeEach(function () {
    [$this->company, $this->manager] = companyWithMember(CompanyRole::Manager, ['base_currency' => 'BDT']);
    $this->actingAs($this->manager);
    inAppPanel($this->company);
    $this->main = Warehouse::factory()->create(['name' => 'Main', 'is_default' => true]);
    $this->local = Customer::factory()->terms(7)->create(['name' => 'Rahim Store', 'currency' => 'BDT']);
    $this->foreign = Customer::factory()->create(['name' => 'Gulf Traders', 'currency' => 'USD']);
    ExchangeRate::query()->create(['currency' => 'USD', 'rate' => '122', 'effective_on' => today()->subDay()->toDateString()]);
});

/**
 * Put stock into the main warehouse.
 */
function inStock(ProductVariant $variant, string $quantity, ?Batch $batch = null, array $serials = []): void
{
    app(StockService::class)->receive($variant, test()->main, $quantity, StockMovementType::Purchase, unitCost: '100', batch: $batch, serials: $serials);
}

/**
 * An order for the local customer: [variant, quantity, unit price].
 *
 * @param  list<array{0: ProductVariant, 1: string, 2: string}>  $lines
 */
function orderFor(array $lines, bool $confirm = true): SalesOrder
{
    $order = SalesOrder::query()->create([
        'customer_id' => test()->local->id,
        'warehouse_id' => test()->main->id,
        'currency' => 'BDT',
        'ordered_on' => today()->toDateString(),
    ]);

    foreach ($lines as [$variant, $quantity, $price]) {
        $order->items()->create(['product_variant_id' => $variant->id, 'quantity' => $quantity, 'unit_price' => $price]);
    }

    $order->recalculateTotals();

    if ($confirm) {
        app(ConfirmSalesOrder::class)($order, test()->manager);
    }

    return $order->fresh();
}

function shipped(array $lines, array $serials = []): SalesOrder
{
    $order = orderFor($lines);
    app(FulfilSalesOrder::class)($order, test()->manager, $serials);

    return $order->fresh();
}

it('creates a customer and keeps one with orders from being deleted', function () {
    Livewire::test(ManageCustomers::class)
        ->callAction(CreateAction::class, ['name' => 'Karim Pharmacy', 'code' => 'karim', 'currency' => 'BDT', 'payment_terms_days' => '30'])
        ->assertHasNoFormErrors();

    $customer = Customer::query()->where('name', 'Karim Pharmacy')->sole();
    orderFor([[stockItem(), '1', '10']], confirm: false);

    expect($customer->code)->toBe('KARIM')
        ->and($customer->payment_terms_days)->toBe(30);

    Livewire::test(ManageCustomers::class)
        ->assertActionVisible(TestAction::make(DeleteAction::class)->table($customer))
        ->assertActionHidden(TestAction::make(DeleteAction::class)->table($this->local));
});

it('creates an order in the customer\'s currency, with list prices converted', function () {
    $vat = TaxRate::factory()->create(['rate' => '5']);
    $phone = ProductVariant::factory()->for(Product::factory()->state(['tax_rate_id' => $vat->id]))->create(['price' => '24400']);

    $undoRepeaterFake = Repeater::fake();

    Livewire::test(CreateSalesOrder::class)
        ->fillForm(['customer_id' => $this->foreign->id])
        ->assertSchemaStateSet(['currency' => 'USD', 'exchange_rate' => '122'])
        ->fillForm(['items' => [['product_variant_id' => $phone->id]]])
        ->assertSchemaStateSet(['items.0.unit_price' => '200.00', 'items.0.tax_rate' => '5'])
        ->fillForm([
            'warehouse_id' => $this->main->id,
            'items' => [['product_variant_id' => $phone->id, 'quantity' => '2', 'unit_price' => '200', 'discount_rate' => '10', 'tax_rate' => '5']],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $undoRepeaterFake();

    $order = SalesOrder::query()->sole();

    expect($order->currency)->toBe('USD')
        ->and((string) $order->total->getAmount())->toBe('378.00')
        ->and((string) $order->base_total->getAmount())->toBe('46116.00')
        ->and($order->status)->toBe(SalesOrderStatus::Draft);
});

it('takes walk-in orders and rejects fractions of whole-unit items', function () {
    $tea = stockItem();

    $undoRepeaterFake = Repeater::fake();

    Livewire::test(CreateSalesOrder::class)
        ->fillForm([
            'warehouse_id' => $this->main->id,
            'items' => [['product_variant_id' => $tea->id, 'quantity' => '1.5', 'unit_price' => '10', 'discount_rate' => '0', 'tax_rate' => '0']],
        ])
        ->call('create')
        ->assertHasFormErrors(['items.0.quantity']);

    Livewire::test(CreateSalesOrder::class)
        ->fillForm([
            'warehouse_id' => $this->main->id,
            'items' => [['product_variant_id' => $tea->id, 'quantity' => '2', 'unit_price' => '10', 'discount_rate' => '0', 'tax_rate' => '0']],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $undoRepeaterFake();

    expect(SalesOrder::query()->sole()->customer_id)->toBeNull();
});

it('edits a draft and updates its totals', function () {
    $tea = stockItem();
    $order = orderFor([[$tea, '10', '80']], confirm: false);

    $undoRepeaterFake = Repeater::fake();

    Livewire::test(EditSalesOrder::class, ['record' => $order->getRouteKey()])
        ->fillForm(['items' => [['product_variant_id' => $tea->id, 'quantity' => '12', 'unit_price' => '80', 'discount_rate' => '0', 'tax_rate' => '5']]])
        ->call('save')
        ->assertHasNoFormErrors();

    $undoRepeaterFake();

    expect((string) $order->fresh()->total->getAmount())->toBe('1008.00');
});

it('confirms, ships with serials, takes payment and completes an order from its page', function () {
    Carbon::setTestNow('2026-12-08 10:00');
    $tea = stockItem();
    $phone = stockItem(TrackingMode::Serial);
    inStock($tea, '10');
    inStock($phone, '2', serials: ['IMEI-1', 'IMEI-2']);
    $order = orderFor([[$tea, '3', '150'], [$phone, '1', '20000']], confirm: false);
    $phoneItem = $order->items()->where('product_variant_id', $phone->id)->sole();

    Livewire::test(ViewSalesOrder::class, ['record' => $order->getRouteKey()])
        ->assertActionHidden('fulfil')
        ->assertActionHidden('recordPayment')
        ->callAction('confirm')
        ->assertNotified(__('sales.notifications.confirmed'));

    Livewire::test(ViewSalesOrder::class, ['record' => $order->getRouteKey()])
        ->assertActionHidden('confirm')
        ->mountAction('fulfil')
        ->callMountedAction()
        ->assertHasFormErrors(["serials.{$phoneItem->id}" => 'required'])
        ->setActionData(['serials' => [$phoneItem->id => ['IMEI-2']]])
        ->callMountedAction()
        ->assertHasNoFormErrors()
        ->assertNotified(__('sales.notifications.fulfilled', ['number' => 'INV-000001']));

    $order->refresh();
    expect($order->status)->toBe(SalesOrderStatus::Fulfilled)
        ->and($order->invoice->due_on->toDateString())->toBe('2026-12-15')
        ->and(SerialNumber::query()->where('serial', 'IMEI-2')->value('status'))->toBe(SerialStatus::Sold)
        ->and(levelOf($tea, $this->main))->toBe('7.000');

    Livewire::test(ViewSalesOrder::class, ['record' => $order->getRouteKey()])
        ->assertActionVisible('invoice')
        ->mountAction('recordPayment')
        ->assertSchemaStateSet(['amount' => '20450.00', 'method' => PaymentMethod::Cash])
        ->setActionData(['amount' => '20450', 'method' => 'mobile', 'reference' => 'BK-9981'])
        ->callMountedAction()
        ->assertNotified(__('sales.notifications.payment_recorded'));

    $order->refresh();
    expect($order->status)->toBe(SalesOrderStatus::Completed)
        ->and($order->payment_status)->toBe(PaymentStatus::Paid)
        ->and($order->payments()->sole()->reference)->toBe('BK-9981');

    Livewire::test(ViewSalesOrder::class, ['record' => $order->getRouteKey()])
        ->assertActionHidden('recordPayment')
        ->assertActionHidden('refund')
        ->assertActionVisible('return');
});

it('shows a refused payment instead of failing', function () {
    $tea = stockItem();
    inStock($tea, '5');
    $order = orderFor([[$tea, '1', '150']]);

    Livewire::test(ViewSalesOrder::class, ['record' => $order->getRouteKey()])
        ->callAction('recordPayment', ['amount' => '150.01', 'method' => 'cash'])
        ->assertHasNoFormErrors()
        ->assertNotified(__('sales.errors.overpayment', ['amount' => MoneyFormatter::format(Money::of('150', 'BDT'))]));

    expect($order->payments()->count())->toBe(0);
});

it('takes goods back on the return screen and refunds the difference', function () {
    $tea = stockItem();
    $milk = stockItem(TrackingMode::Batch);
    $phone = stockItem(TrackingMode::Serial);
    $lot = Batch::factory()->for($milk, 'variant')->create(['lot_number' => 'M-1', 'expires_on' => today()->addMonth()]);
    inStock($tea, '10');
    inStock($milk, '10', $lot);
    inStock($phone, '2', serials: ['IMEI-1', 'IMEI-2']);
    $order = orderFor([[$tea, '4', '100'], [$milk, '2', '50'], [$phone, '2', '1000']]);
    [$teaItem, $milkItem, $phoneItem] = $order->items()->orderBy('id')->get()->all();
    app(FulfilSalesOrder::class)($order, $this->manager, [$phoneItem->id => ['IMEI-1', 'IMEI-2']]);
    app(RecordSalesPayment::class)($order, $this->manager, PaymentKind::Payment, ['amount' => '2500', 'method' => 'cash']);

    $undoRepeaterFake = Repeater::fake();

    Livewire::test(ReturnGoods::class, ['record' => $order->getRouteKey()])
        ->assertSchemaStateSet(['warehouse_id' => $this->main->id, 'lines.1.batch_id' => $lot->id])
        ->fillForm([
            'note' => 'Wrong flavour',
            'lines' => [
                ['sales_order_item_id' => $teaItem->id, 'quantity' => '1', 'restock' => true],
                ['sales_order_item_id' => $milkItem->id, 'quantity' => '2', 'batch_id' => $lot->id, 'restock' => false],
                ['sales_order_item_id' => $phoneItem->id, 'serials' => ['IMEI-2'], 'restock' => true],
            ],
        ])
        ->call('saveReturn')
        ->assertHasNoFormErrors()
        ->assertNotified(__('sales.notifications.returned'))
        ->assertRedirect();

    $undoRepeaterFake();

    $order->refresh();
    expect((string) $order->returned_total->getAmount())->toBe('1200.00')
        ->and($order->payment_status)->toBe(PaymentStatus::RefundDue)
        ->and(levelOf($tea, $this->main))->toBe('7.000')
        ->and(levelOf($milk, $this->main, $lot))->toBe('8.000')
        ->and(SerialNumber::query()->where('serial', 'IMEI-2')->value('status'))->toBe(SerialStatus::InStock)
        ->and($order->returns()->sole()->note)->toBe('Wrong flavour');

    Livewire::test(ViewSalesOrder::class, ['record' => $order->getRouteKey()])
        ->mountAction('refund')
        ->assertSchemaStateSet(['amount' => '1200.00'])
        ->callMountedAction()
        ->assertNotified(__('sales.notifications.refunded'));

    expect($order->fresh()->status)->toBe(SalesOrderStatus::Completed);
});

it('cancels an order from its page, releasing its stock', function () {
    $tea = stockItem();
    inStock($tea, '5');
    $order = orderFor([[$tea, '5', '100']]);

    Livewire::test(ViewSalesOrder::class, ['record' => $order->getRouteKey()])
        ->callAction('cancel')
        ->assertNotified(__('sales.notifications.cancelled'));

    expect($order->fresh()->status)->toBe(SalesOrderStatus::Cancelled)
        ->and(StockLevel::query()->sum('reserved'))->toEqual(0);
});

it('lists invoices with what is owed and filters the overdue ones', function () {
    Carbon::setTestNow('2026-12-08 10:00');
    $tea = stockItem();
    inStock($tea, '10');
    $due = shipped([[$tea, '1', '100']]);
    $paid = shipped([[$tea, '1', '100']]);
    app(RecordSalesPayment::class)($paid, $this->manager, PaymentKind::Payment, ['amount' => '100', 'method' => 'cash']);

    Carbon::setTestNow('2026-12-20 10:00');

    Livewire::test(ListInvoices::class)
        ->assertCanSeeTableRecords([$due->invoice, $paid->invoice])
        ->filterTable('overdue')
        ->assertCanSeeTableRecords([$due->invoice])
        ->assertCanNotSeeTableRecords([$paid->invoice]);
});

it('lets staff draft and ship but not confirm orders or handle money', function () {
    $staff = memberWith($this->company, CompanyRole::Staff);
    $tea = stockItem();
    inStock($tea, '5');
    $draft = orderFor([[$tea, '1', '100']], confirm: false);
    $confirmed = orderFor([[$tea, '1', '100']]);

    $this->actingAs($staff);

    Livewire::test(ViewSalesOrder::class, ['record' => $draft->getRouteKey()])
        ->assertActionHidden('confirm')
        ->assertActionVisible('edit');

    Livewire::test(ViewSalesOrder::class, ['record' => $confirmed->getRouteKey()])
        ->assertActionVisible('fulfil')
        ->assertActionHidden('recordPayment')
        ->assertActionHidden('cancel');

    $this->get("/app/{$this->company->slug}/customers")->assertOk();

    $this->actingAs(memberWith($this->company, CompanyRole::Cashier));
    $this->get("/app/{$this->company->slug}/sales-orders")->assertForbidden();
    $this->get("/app/{$this->company->slug}/invoices")->assertForbidden();
});

it('lets viewers look but not change anything', function () {
    $tea = stockItem();
    inStock($tea, '5');
    $order = shipped([[$tea, '1', '100']]);
    $this->actingAs(memberWith($this->company, CompanyRole::Viewer));

    $this->get("/app/{$this->company->slug}/sales-orders/{$order->id}")->assertOk();
    $this->get("/app/{$this->company->slug}/sales-orders/create")->assertForbidden();
    $this->get("/app/{$this->company->slug}/sales-orders/{$order->id}/return")->assertForbidden();
    $this->get(InvoicePdfController::url($order->invoice))->assertOk();
});

it('renders every sales page, in both languages', function (string $locale) {
    $this->manager->forceFill(['locale' => $locale])->save();
    $milk = stockItem(TrackingMode::Batch);
    $lot = Batch::factory()->for($milk, 'variant')->create(['lot_number' => 'M-1', 'expires_on' => today()->addMonth()]);
    inStock($milk, '10', $lot);
    $draft = orderFor([[$milk, '1', '50']], confirm: false);
    $order = shipped([[$milk, '3', '50']]);
    app(RecordSalesPayment::class)($order, $this->manager, PaymentKind::Payment, ['amount' => '100', 'method' => 'card']);
    $return = app(ReturnSalesOrder::class)($order, $this->manager, [], [
        ['sales_order_item_id' => $order->items()->sole()->id, 'quantity' => '1', 'batch_id' => $lot->id],
    ]);

    foreach ([
        'customers', 'sales-orders', 'sales-orders/create', "sales-orders/{$draft->id}", "sales-orders/{$draft->id}/edit",
        "sales-orders/{$order->id}", "sales-orders/{$order->id}/return", 'invoices', 'sales-returns', "sales-returns/{$return->id}",
    ] as $path) {
        $this->get("/app/{$this->company->slug}/{$path}")->assertOk();
    }
})->with(['en', 'bn']);

it('prints an invoice as a PDF, in Bangla too', function (string $locale) {
    $this->manager->forceFill(['locale' => $locale])->save();
    $rice = ProductVariant::factory()->for(Product::factory()->state(['name' => ['en' => 'Rice', 'bn' => 'চিনিগুঁড়া চাল']]))->create();
    inStock($rice, '10');
    $order = shipped([[$rice, '5', '120.125']]);
    app(RecordSalesPayment::class)($order, $this->manager, PaymentKind::Payment, ['amount' => '100', 'method' => 'cash']);

    $response = $this->get(InvoicePdfController::url($order->invoice));

    $response->assertOk()
        ->assertHeader('Content-Type', 'application/pdf')
        ->assertHeader('Content-Disposition', 'inline; filename="'.$order->invoice->number.'.pdf"');

    expect($response->getContent())->toStartWith('%PDF');
})->with(['en', 'bn']);

it('does not show another company\'s invoices or orders', function () {
    $other = Company::factory()->create(['base_currency' => 'BDT']);
    [$foreignOrder, $foreignInvoice] = asCompany($other, function () {
        $order = SalesOrder::query()->create([
            'warehouse_id' => Warehouse::factory()->create()->id,
            'currency' => 'BDT', 'ordered_on' => today()->toDateString(),
        ]);
        $invoice = Invoice::query()->forceCreate(['sales_order_id' => $order->id, 'issued_on' => today(), 'due_on' => today()]);

        return [$order, $invoice];
    });

    $this->get(route('filament.app.invoices.pdf', ['tenant' => $this->company, 'invoice' => $foreignInvoice->id]))->assertNotFound();
    $this->get("/app/{$this->company->slug}/sales-orders/{$foreignOrder->id}")->assertNotFound();

    expect(Filament::getTenant()->is($this->company))->toBeTrue();
});

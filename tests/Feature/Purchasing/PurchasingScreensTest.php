<?php

use App\Actions\Purchasing\PlacePurchaseOrder;
use App\Actions\Purchasing\ReceivePurchaseOrder;
use App\Enums\CompanyRole;
use App\Enums\PurchaseOrderStatus;
use App\Enums\StockMovementType;
use App\Enums\TrackingMode;
use App\Filament\App\Resources\PurchaseOrders\Pages\CreatePurchaseOrder;
use App\Filament\App\Resources\PurchaseOrders\Pages\EditPurchaseOrder;
use App\Filament\App\Resources\PurchaseOrders\Pages\ReceiveGoods;
use App\Filament\App\Resources\PurchaseOrders\Pages\ViewPurchaseOrder;
use App\Filament\App\Resources\Suppliers\Pages\ManageSuppliers;
use App\Http\Controllers\PurchaseOrderPdfController;
use App\Models\Batch;
use App\Models\Company;
use App\Models\ExchangeRate;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\PurchaseOrder;
use App\Models\SerialNumber;
use App\Models\Supplier;
use App\Models\TaxRate;
use App\Models\Warehouse;
use App\Services\Inventory\StockService;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\Repeater;
use Livewire\Livewire;

beforeEach(function () {
    [$this->company, $this->manager] = companyWithMember(CompanyRole::Manager, ['base_currency' => 'BDT']);
    $this->actingAs($this->manager);
    inAppPanel($this->company);
    $this->main = Warehouse::factory()->create(['name' => 'Main', 'is_default' => true]);
    $this->local = Supplier::factory()->create(['name' => 'Karim Wholesale', 'currency' => 'BDT', 'lead_time_days' => 3]);
    $this->foreign = Supplier::factory()->create(['name' => 'Pearl River', 'currency' => 'USD', 'lead_time_days' => 21]);
    ExchangeRate::query()->create(['currency' => 'USD', 'rate' => '122', 'effective_on' => today()->subDay()->toDateString()]);
});

/**
 * A placed order for the given items: [variant, quantity, unit cost].
 *
 * @param  list<array{0: ProductVariant, 1: string, 2: string}>  $lines
 */
function placedOrder(array $lines, bool $place = true): PurchaseOrder
{
    $order = PurchaseOrder::query()->create([
        'supplier_id' => test()->local->id,
        'warehouse_id' => test()->main->id,
        'currency' => 'BDT',
        'ordered_on' => today()->toDateString(),
    ]);

    foreach ($lines as [$variant, $quantity, $cost]) {
        $order->items()->create(['product_variant_id' => $variant->id, 'quantity' => $quantity, 'unit_cost' => $cost]);
    }

    $order->recalculateTotals();

    if ($place) {
        app(PlacePurchaseOrder::class)($order, test()->manager);
    }

    return $order->fresh();
}

it('creates a supplier and keeps one with orders from being deleted', function () {
    Livewire::test(ManageSuppliers::class)
        ->callAction(CreateAction::class, ['name' => 'Rahim Traders', 'code' => 'rahim', 'currency' => 'BDT', 'lead_time_days' => '2'])
        ->assertHasNoFormErrors();

    $supplier = Supplier::query()->where('name', 'Rahim Traders')->sole();
    placedOrder([[stockItem(), '1', '10']], place: false);

    expect($supplier->code)->toBe('RAHIM');

    Livewire::test(ManageSuppliers::class)
        ->assertActionVisible(TestAction::make(DeleteAction::class)->table($supplier))
        ->assertActionHidden(TestAction::make(DeleteAction::class)->table($this->local));
});

it('creates an order in the supplier\'s currency at today\'s rate, then places it', function () {
    $vat = TaxRate::factory()->create(['rate' => '15']);
    $phone = ProductVariant::factory()->for(Product::factory()->state(['tax_rate_id' => $vat->id]))->create(['sku' => 'PHONE-1']);

    $undoRepeaterFake = Repeater::fake();

    Livewire::test(CreatePurchaseOrder::class)
        ->fillForm(['supplier_id' => $this->foreign->id])
        ->assertSchemaStateSet([
            'currency' => 'USD',
            'exchange_rate' => '122',
            'expected_on' => today()->addDays(21)->toDateString(),
        ])
        ->fillForm([
            'warehouse_id' => $this->main->id,
            'items' => [['product_variant_id' => $phone->id, 'quantity' => '10', 'unit_cost' => '118.5', 'tax_rate' => '0']],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $undoRepeaterFake();

    $order = PurchaseOrder::query()->sole();

    expect($order->currency)->toBe('USD')
        ->and($order->exchange_rate)->toBe('122.0000000000')
        ->and((string) $order->total->getAmount())->toBe('1185.00')
        ->and((string) $order->base_total->getAmount())->toBe('144570.00');

    Livewire::test(ViewPurchaseOrder::class, ['record' => $order->getRouteKey()])
        ->assertActionHidden('receive')
        ->callAction('place')
        ->assertNotified(__('purchasing.notifications.placed'));

    expect($order->fresh()->status)->toBe(PurchaseOrderStatus::Ordered);

    Livewire::test(ViewPurchaseOrder::class, ['record' => $order->getRouteKey()])
        ->assertActionHidden('place')
        ->assertActionVisible('receive');

    $this->get("/app/{$this->company->slug}/purchase-orders/{$order->id}/edit")->assertForbidden();
});

it('fills the tax rate and list cost when an item is picked', function () {
    $vat = TaxRate::factory()->create(['rate' => '7.5']);
    $tea = ProductVariant::factory()->for(Product::factory()->state(['tax_rate_id' => $vat->id]))->create(['cost' => '88.50']);

    $undoRepeaterFake = Repeater::fake();

    Livewire::test(CreatePurchaseOrder::class)
        ->fillForm(['supplier_id' => $this->local->id, 'items' => [['product_variant_id' => $tea->id]]])
        ->assertSchemaStateSet(['items.0.unit_cost' => '88.50', 'items.0.tax_rate' => '7.5', 'exchange_rate' => '1']);

    $undoRepeaterFake();
});

it('rejects fractions of whole-unit items and the same item twice', function () {
    $tea = stockItem();

    $undoRepeaterFake = Repeater::fake();

    Livewire::test(CreatePurchaseOrder::class)
        ->fillForm([
            'supplier_id' => $this->local->id,
            'warehouse_id' => $this->main->id,
            'items' => [
                ['product_variant_id' => $tea->id, 'quantity' => '1.5', 'unit_cost' => '10', 'tax_rate' => '0'],
                ['product_variant_id' => $tea->id, 'quantity' => '1', 'unit_cost' => '10', 'tax_rate' => '0'],
            ],
        ])
        ->call('create')
        ->assertHasFormErrors(['items.0.quantity', 'items.0.product_variant_id']);

    $undoRepeaterFake();

    expect(PurchaseOrder::query()->count())->toBe(0);
});

it('edits a draft and updates its totals', function () {
    $tea = stockItem();
    $order = placedOrder([[$tea, '10', '80']], place: false);

    $undoRepeaterFake = Repeater::fake();

    Livewire::test(EditPurchaseOrder::class, ['record' => $order->getRouteKey()])
        ->fillForm(['items' => [['product_variant_id' => $tea->id, 'quantity' => '12', 'unit_cost' => '80', 'tax_rate' => '5']]])
        ->call('save')
        ->assertHasNoFormErrors();

    $undoRepeaterFake();

    expect((string) $order->fresh()->total->getAmount())->toBe('1008.00');
});

it('receives goods on the receive screen: plain, batch and serial items', function () {
    $tea = stockItem();
    $rice = stockItem(TrackingMode::Batch);
    $phone = stockItem(TrackingMode::Serial);
    $order = placedOrder([[$tea, '10', '80'], [$rice, '20', '120'], [$phone, '2', '15000']]);
    [$teaItem, $riceItem, $phoneItem] = $order->items()->orderBy('id')->get()->all();

    $undoRepeaterFake = Repeater::fake();

    Livewire::test(ReceiveGoods::class, ['record' => $order->getRouteKey()])
        ->assertSchemaStateSet(['warehouse_id' => $this->main->id, 'lines.0.quantity' => '10', 'lines.1.quantity' => '20'])
        ->fillForm([
            'supplier_reference' => 'DN-77',
            'lines' => [
                ['purchase_order_item_id' => $teaItem->id, 'quantity' => '6'],
                ['purchase_order_item_id' => $riceItem->id, 'quantity' => '20', 'lot_number' => 'R-1', 'expires_on' => '2027-12-31'],
                ['purchase_order_item_id' => $phoneItem->id, 'serials' => ['IMEI-1', 'IMEI-2']],
            ],
        ])
        ->call('receive')
        ->assertHasNoFormErrors()
        ->assertNotified(__('purchasing.notifications.received'))
        ->assertRedirect();

    $undoRepeaterFake();

    expect($order->fresh()->status)->toBe(PurchaseOrderStatus::PartiallyReceived)
        ->and(levelOf($tea, $this->main))->toBe('6.000')
        ->and(levelOf($rice, $this->main, Batch::query()->sole()))->toBe('20.000')
        ->and(SerialNumber::query()->count())->toBe(2)
        ->and($order->receipts()->sole()->supplier_reference)->toBe('DN-77');
});

it('asks for a lot number on the receive screen and shows stock errors', function () {
    $rice = stockItem(TrackingMode::Batch);
    $phone = stockItem(TrackingMode::Serial);
    $order = placedOrder([[$rice, '5', '120'], [$phone, '1', '15000']]);
    [$riceItem, $phoneItem] = $order->items()->orderBy('id')->get()->all();

    $undoRepeaterFake = Repeater::fake();

    Livewire::test(ReceiveGoods::class, ['record' => $order->getRouteKey()])
        ->fillForm(['lines' => [['purchase_order_item_id' => $riceItem->id, 'quantity' => '5']]])
        ->call('receive')
        ->assertHasFormErrors(['lines.0.lot_number' => 'required']);

    // A serial number that is already in stock.
    app(StockService::class)->receive($phone, $this->main, 1, StockMovementType::Adjustment, serials: ['IMEI-1']);

    Livewire::test(ReceiveGoods::class, ['record' => $order->getRouteKey()])
        ->fillForm(['lines' => [['purchase_order_item_id' => $phoneItem->id, 'serials' => ['IMEI-1']]]])
        ->call('receive')
        ->assertNotified(__('inventory.errors.serial_in_stock', ['serial' => 'IMEI-1']))
        ->assertNoRedirect();

    $undoRepeaterFake();

    expect($order->receipts()->count())->toBe(0);
});

it('lets staff draft and receive but not place, cancel or close orders', function () {
    $staff = memberWith($this->company, CompanyRole::Staff);
    $draft = placedOrder([[stockItem(), '5', '80']], place: false);
    $placed = placedOrder([[stockItem(), '5', '80']]);

    $this->actingAs($staff);

    Livewire::test(ViewPurchaseOrder::class, ['record' => $draft->getRouteKey()])
        ->assertActionHidden('place')
        ->assertActionHidden('cancel')
        ->assertActionVisible('edit');

    Livewire::test(ViewPurchaseOrder::class, ['record' => $placed->getRouteKey()])
        ->assertActionVisible('receive')
        ->assertActionHidden('cancel');

    $this->get("/app/{$this->company->slug}/purchase-orders/{$placed->id}/receive")->assertOk();
    $this->get("/app/{$this->company->slug}/suppliers")->assertOk();

    $this->actingAs(memberWith($this->company, CompanyRole::Cashier));
    $this->get("/app/{$this->company->slug}/purchase-orders")->assertForbidden();
    $this->get("/app/{$this->company->slug}/goods-receipts")->assertForbidden();
});

it('lets viewers look but not change anything', function () {
    $placed = placedOrder([[stockItem(), '5', '80']]);
    $this->actingAs(memberWith($this->company, CompanyRole::Viewer));

    $this->get("/app/{$this->company->slug}/purchase-orders/{$placed->id}")->assertOk();
    $this->get("/app/{$this->company->slug}/purchase-orders/create")->assertForbidden();
    $this->get("/app/{$this->company->slug}/purchase-orders/{$placed->id}/receive")->assertForbidden();
});

it('cancels and closes orders from the order page', function () {
    $tea = stockItem();
    $toCancel = placedOrder([[$tea, '5', '80']]);
    $toClose = placedOrder([[$tea, '5', '80']]);
    app(ReceivePurchaseOrder::class)($toClose, $this->manager, [], [['purchase_order_item_id' => $toClose->items()->sole()->id, 'quantity' => '2']]);

    Livewire::test(ViewPurchaseOrder::class, ['record' => $toCancel->getRouteKey()])
        ->assertActionHidden('close')
        ->callAction('cancel')
        ->assertNotified(__('purchasing.notifications.cancelled'));

    Livewire::test(ViewPurchaseOrder::class, ['record' => $toClose->getRouteKey()])
        ->assertActionHidden('cancel')
        ->callAction('close')
        ->assertNotified(__('purchasing.notifications.closed'));

    expect($toCancel->fresh()->status)->toBe(PurchaseOrderStatus::Cancelled)
        ->and($toClose->fresh()->status)->toBe(PurchaseOrderStatus::Closed);
});

it('renders every purchasing page, in both languages', function (string $locale) {
    $this->manager->forceFill(['locale' => $locale])->save();
    $rice = stockItem(TrackingMode::Batch);
    $draft = placedOrder([[$rice, '5', '120']], place: false);
    $foreign = PurchaseOrder::query()->create([
        'supplier_id' => $this->foreign->id, 'warehouse_id' => $this->main->id,
        'currency' => 'USD', 'exchange_rate' => '122', 'ordered_on' => today()->toDateString(),
    ]);
    $foreign->items()->create(['product_variant_id' => $rice->id, 'quantity' => '10', 'unit_cost' => '0.0125']);
    app(PlacePurchaseOrder::class)($foreign, $this->manager);
    $receipt = app(ReceivePurchaseOrder::class)($foreign, $this->manager, [], [
        ['purchase_order_item_id' => $foreign->items()->sole()->id, 'quantity' => '4', 'lot_number' => 'L-1', 'expires_on' => '2027-01-01'],
    ]);

    foreach ([
        'suppliers', 'purchase-orders', 'purchase-orders/create', "purchase-orders/{$draft->id}", "purchase-orders/{$draft->id}/edit",
        "purchase-orders/{$foreign->id}", "purchase-orders/{$foreign->id}/receive", 'goods-receipts', "goods-receipts/{$receipt->id}",
        "products/{$rice->product_id}/edit",
    ] as $path) {
        $this->get("/app/{$this->company->slug}/{$path}")->assertOk();
    }
})->with(['en', 'bn']);

it('prints an order as a PDF, in Bangla too', function (string $locale) {
    $this->manager->forceFill(['locale' => $locale])->save();
    $rice = ProductVariant::factory()->for(Product::factory()->state(['name' => ['en' => 'Rice', 'bn' => 'চিনিগুঁড়া চাল']]))->create();
    $order = placedOrder([[$rice, '5', '120.125']]);

    $response = $this->get(PurchaseOrderPdfController::url($order));

    $response->assertOk()
        ->assertHeader('Content-Type', 'application/pdf')
        ->assertHeader('Content-Disposition', 'inline; filename="'.$order->number.'.pdf"');

    expect($response->getContent())->toStartWith('%PDF');

    $this->get(PurchaseOrderPdfController::url($order, download: true))
        ->assertHeader('Content-Disposition', 'attachment; filename="'.$order->number.'.pdf"');
})->with(['en', 'bn']);

it('does not print another company\'s order', function () {
    $other = Company::factory()->create(['base_currency' => 'BDT']);
    $foreignOrder = asCompany($other, function () {
        $supplier = Supplier::factory()->create();
        $order = PurchaseOrder::query()->create([
            'supplier_id' => $supplier->id, 'warehouse_id' => Warehouse::factory()->create()->id,
            'currency' => 'BDT', 'ordered_on' => today()->toDateString(),
        ]);

        return $order;
    });

    $this->get(route('filament.app.purchase-orders.pdf', ['tenant' => $this->company, 'purchaseOrder' => $foreignOrder->id]))->assertNotFound();
    $this->get("/app/{$this->company->slug}/purchase-orders/{$foreignOrder->id}")->assertNotFound();

    expect(Filament::getTenant()->is($this->company))->toBeTrue();
});

<?php

use App\Actions\Pos\CompletePosSale;
use App\Actions\Pos\OpenPosSession;
use App\Enums\CompanyRole;
use App\Enums\SalesOrderStatus;
use App\Enums\TrackingMode;
use App\Filament\App\Pages\PointOfSale;
use App\Filament\App\Resources\PosRegisters\Pages\ManagePosRegisters;
use App\Filament\App\Resources\PosSessions\Pages\ListPosSessions;
use App\Filament\App\Resources\PosSessions\Pages\ViewPosSession;
use App\Filament\App\Resources\SalesOrders\Pages\ViewSalesOrder;
use App\Http\Controllers\PosReceiptController;
use App\Models\Company;
use App\Models\PosRegister;
use App\Models\PosSession;
use App\Models\SalesOrder;
use App\Models\Warehouse;
use App\Support\Money\MoneyFormatter;
use Brick\Money\Money;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\Testing\TestAction;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

beforeEach(function () {
    [$this->company, $this->manager] = companyWithMember(CompanyRole::Manager, ['base_currency' => 'BDT']);
    $this->cashier = memberWith($this->company, CompanyRole::Cashier);
    $this->actingAs($this->cashier);
    inAppPanel($this->company);
    $this->shop = Warehouse::factory()->create(['name' => 'Shop', 'is_default' => true]);
    $this->register = PosRegister::factory()->create(['name' => 'Till 1', 'warehouse_id' => $this->shop->id, 'receipt_footer' => 'No returns after 7 days']);
});

function openTill(): PosSession
{
    return app(OpenPosSession::class)(test()->register, test()->cashier, '1000');
}

it('lets cashiers use the till, and not viewers', function () {
    $this->get("/app/{$this->company->slug}/pos")->assertOk()->assertSee(__('pos.help.no_session_heading'));

    openTill();
    stockItem(variant: ['sku' => 'SOAP-1']);
    $this->get("/app/{$this->company->slug}/pos")->assertOk()->assertSee('Till 1')->assertSee('SOAP-1')->assertSee(__('pos.help.empty_cart'));

    $this->actingAs(memberWith($this->company, CompanyRole::Viewer))
        ->get("/app/{$this->company->slug}/pos")
        ->assertForbidden();
});

it('opens the till, scans items into the cart and takes cash', function () {
    $soap = stockItem(variant: ['price' => '120', 'barcode' => '8901234']);
    receiveStock($soap, $this->shop, '10');

    $page = Livewire::test(PointOfSale::class)
        ->callAction('openSession', ['pos_register_id' => $this->register->id, 'opening_cash' => '1000'])
        ->assertHasNoActionErrors()
        ->set('code', '8901234')
        ->call('scan')
        ->call('scan', '8901234')
        ->assertSet('code', '')
        ->assertSee($soap->displayName())
        ->assertSee(__('pos.actions.charge', ['amount' => MoneyFormatter::format(Money::of('240', 'BDT'))]));

    expect($page->get('cart'))->toHaveKey('v'.$soap->id)
        ->and($page->get('cart')['v'.$soap->id]['quantity'])->toBe('2');

    $page->callAction('checkout', ['method' => 'cash', 'tendered' => '300'])
        ->assertHasNoActionErrors()
        ->assertSet('cart', [])
        ->assertNotified(__('pos.notifications.sold', ['number' => SalesOrder::query()->value('number')]));

    $order = SalesOrder::query()->sole();
    expect($page->get('lastSale'))->toBe([
        'number' => $order->number,
        'change' => MoneyFormatter::format(Money::of('60', 'BDT')),
        'receipt' => PosReceiptController::url($order, print: true),
    ])
        ->and($order->status)->toBe(SalesOrderStatus::Completed)
        ->and(levelOf($soap, $this->shop))->toBe('8.000');

    $page->assertSee(__('pos.actions.print_receipt'));
});

it('changes quantities in the cart and drops a line stepped down to zero', function () {
    openTill();
    $soap = stockItem(variant: ['price' => '120']);
    $key = 'v'.$soap->id;

    $page = Livewire::test(PointOfSale::class)
        ->call('add', $soap->id)
        ->call('increment', $key)
        ->call('increment', $key);
    expect($page->get('cart')[$key]['quantity'])->toBe('3');

    $page->set("cart.{$key}.quantity", 'junk');
    expect($page->get('cart')[$key]['quantity'])->toBe('1');

    $page->set("cart.{$key}.discount_rate", '150');
    expect($page->get('cart')[$key]['discount_rate'])->toBe('0');

    $page->set("cart.{$key}.discount_rate", '10')->assertNotNotified();
    expect($page->get('cart')[$key]['discount_rate'])->toBe('10');
    $page->set("cart.{$key}.discount_rate", '10.5')->assertNotified(__('pos.errors.discount_limit', ['max' => 10]));
    expect($page->get('cart')[$key]['discount_rate'])->toBe('10');

    $page->call('decrement', $key);
    expect($page->get('cart'))->toBe([]);
});

it('takes serial units by their serial number only', function () {
    openTill();
    $phone = stockItem(TrackingMode::Serial, ['price' => '15000', 'barcode' => 'PHONE']);
    receiveStock($phone, $this->shop, '2', serials: ['IMEI-1', 'IMEI-2']);

    $page = Livewire::test(PointOfSale::class)
        ->call('scan', 'PHONE')
        ->assertNotified(__('pos.errors.scan_serial', ['item' => $phone->displayName()]))
        ->call('scan', 'IMEI-1')
        ->call('scan', 'IMEI-2')
        ->call('scan', 'IMEI-2')
        ->assertNotified(__('pos.errors.serial_in_cart', ['serial' => 'IMEI-2']))
        ->call('scan', 'NOPE')
        ->assertNotified(__('pos.errors.not_found', ['code' => 'NOPE']));

    expect($page->get('cart')['v'.$phone->id])->toMatchArray(['quantity' => '2', 'serials' => ['IMEI-1', 'IMEI-2']]);

    $page->call('removeSerial', 'v'.$phone->id, 'IMEI-1');
    expect($page->get('cart')['v'.$phone->id])->toMatchArray(['quantity' => '1', 'serials' => ['IMEI-2']]);
});

it('closes the till with a cash count', function () {
    $session = openTill();

    Livewire::test(PointOfSale::class)
        ->callAction('closeSession', ['counted_cash' => '1000'])
        ->assertHasNoActionErrors();

    expect($session->fresh()->isOpen())->toBeFalse()
        ->and((string) $session->fresh()->cashDifference()?->getAmount())->toBe('0.00');
});

it('prints the receipt of a till sale as an 80mm PDF', function () {
    $session = openTill();
    $soap = stockItem(variant: ['price' => '120']);
    receiveStock($soap, $this->shop, '5');
    $order = app(CompletePosSale::class)($session, $this->cashier, [['variant_id' => $soap->id, 'quantity' => '1']], [['method' => 'cash', 'amount' => '120', 'tendered' => '200']]);

    $response = $this->get(PosReceiptController::url($order));
    $response->assertOk()->assertHeader('Content-Type', 'application/pdf');
    expect($response->getContent())->toStartWith('%PDF');

    // Also from the order's page; orders entered in the panel have invoices, not receipts.
    $this->actingAs($this->manager);
    Livewire::test(ViewSalesOrder::class, ['record' => $order->id])->assertActionVisible('receipt');
    $manual = SalesOrder::query()->forceCreate(['warehouse_id' => $this->shop->id, 'currency' => 'BDT', 'ordered_on' => today()->toDateString()]);
    Livewire::test(ViewSalesOrder::class, ['record' => $manual->id])->assertActionHidden('receipt');
    $this->get(PosReceiptController::url($manual))->assertForbidden();

    // Another company's sale is simply not found.
    $other = Company::factory()->create();
    $this->get(route('filament.app.pos.receipt', ['tenant' => $other, 'order' => $order->id]))->assertNotFound();
});

it('lets managers set up registers and review sessions, and not cashiers', function () {
    $this->actingAs($this->manager);

    Livewire::test(ManagePosRegisters::class)
        ->callAction(CreateAction::class, ['name' => 'Till 2', 'warehouse_id' => $this->shop->id])
        ->assertHasNoActionErrors()
        ->assertActionVisible(TestAction::make(DeleteAction::class)->table(PosRegister::query()->where('name', 'Till 2')->sole()));

    $session = app(OpenPosSession::class)($this->register, $this->cashier, '0');

    Livewire::test(ManagePosRegisters::class)
        ->assertActionHidden(TestAction::make(DeleteAction::class)->table($this->register));

    Livewire::test(ListPosSessions::class)->assertCanSeeTableRecords([$session]);

    // A session left open is closed by a manager from its page.
    Livewire::test(ViewPosSession::class, ['record' => $session->id])
        ->callAction('close', ['counted_cash' => '0'])
        ->assertHasNoActionErrors();
    expect($session->fresh()->isOpen())->toBeFalse();

    $this->actingAs($this->cashier);
    $this->get("/app/{$this->company->slug}/pos-registers")->assertForbidden();
    $this->get("/app/{$this->company->slug}/pos-sessions")->assertForbidden();
});

it('does not let the browser set the customer directly', function () {
    openTill();

    Livewire::test(PointOfSale::class)->set('customerId', 1);
})->throws(CannotUpdateLockedPropertyException::class);

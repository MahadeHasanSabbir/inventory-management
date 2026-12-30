<?php

use App\Actions\Sales\CancelSalesOrder;
use App\Actions\Sales\FulfilSalesOrder;
use App\Enums\CompanyRole;
use App\Enums\DeliveryStatus;
use App\Enums\SalesOrderStatus;
use App\Enums\ShopPaymentStatus;
use App\Filament\App\Resources\SalesOrders\Pages\ListSalesOrders;
use App\Filament\App\Resources\SalesOrders\Pages\ViewSalesOrder;
use App\Filament\App\Resources\SalesOrders\SalesOrderResource;
use App\Models\SalesOrder;
use App\Models\ShopPayment;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

beforeEach(function () {
    Storage::fake('public');
    Notification::fake();
    $company = shopWithOrders();
    $this->order = placedShopOrder();
    $this->staff = memberWith($company, CompanyRole::Staff);
    $this->manager = memberWith($company, CompanyRole::Manager);
    $this->actingAs($this->staff, 'web');
    inAppPanel($company);
});

function orderPage(?SalesOrder $order = null): Testable
{
    return Livewire::test(ViewSalesOrder::class, ['record' => ($order ?? test()->order)->getRouteKey()]);
}

it('shows who and where an online order goes to', function () {
    orderPage()->assertOk()
        ->assertSee('Rahim Uddin')->assertSee('+8801711000000')->assertSee('House 12, Road 5, Dhanmondi, Dhaka')
        ->assertSee('Inside Dhaka')->assertSee('Cash on delivery');

    $manual = SalesOrder::query()->create(['warehouse_id' => $this->warehouse->id, 'currency' => 'BDT', 'ordered_on' => today()]);
    orderPage($manual)->assertOk()->assertDontSee(__('shop.order.section'))->assertActionHidden('updateDelivery');
});

it('lets staff pack, ship and deliver with tracking', function () {
    orderPage()->callAction('updateDelivery', ['status' => 'packed'])->assertHasNoActionErrors();
    expect($this->order->delivery()->sole()->status)->toBe(DeliveryStatus::Packed);

    orderPage()->callAction('fulfil', ['courier' => 'Pathao', 'tracking_code' => 'P1', 'tracking_url' => 'javascript:alert(1)'])
        ->assertHasActionErrors(['tracking_url']);
    orderPage()->callAction('fulfil', ['courier' => 'Pathao', 'tracking_code' => 'P1', 'tracking_url' => 'https://pathao.com/P1'])
        ->assertHasNoActionErrors();

    $delivery = $this->order->delivery()->sole();
    expect($delivery->status)->toBe(DeliveryStatus::Shipped)
        ->and($delivery->courier)->toBe('Pathao')
        ->and($this->order->refresh()->status)->toBe(SalesOrderStatus::Fulfilled);

    orderPage()->callAction('updateDelivery', ['status' => 'delivered'])->assertHasNoActionErrors();
    expect($delivery->refresh()->status)->toBe(DeliveryStatus::Delivered)->and($delivery->tracking_code)->toBe('P1');
});

it('doesn\'t offer to ship an order still to be paid online', function () {
    $waiting = placedShopOrder(['payment_method' => 'sslcommerz']);
    $this->actingAs($this->staff, 'web');

    orderPage($waiting)->assertActionHidden('fulfil')->assertActionHidden('updateDelivery');
    expect(SalesOrderResource::getNavigationBadge())->toBe('1');

    // Nor do the pages call it "to pack", or a cancelled one.
    orderPage($waiting)->assertSee(__('shop.order.awaits_payment'))->assertDontSee(DeliveryStatus::Pending->getLabel());
    Livewire::test(ListSalesOrders::class)->filterTable('delivery', 'pending')->assertCanSeeTableRecords([$this->order])->assertCanNotSeeTableRecords([$waiting]);
    app(CancelSalesOrder::class)($waiting, null);
    orderPage($waiting)->assertDontSee(DeliveryStatus::Pending->getLabel());
});

it('lets only those who may ship update the delivery', function () {
    $this->actingAs(memberWith($this->company, CompanyRole::Viewer), 'web');
    orderPage()->assertOk()->assertActionHidden('updateDelivery')->assertActionHidden('fulfil');
});

it('asks for money that has to go back, from those who handle money', function () {
    $payment = ShopPayment::query()->forceCreate([
        'sales_order_id' => $this->order->id, 'transaction_id' => 'T1', 'status' => ShopPaymentStatus::RefundDue, 'currency' => 'BDT',
        'amount' => '300', 'return_url' => 'https://shop.example/x', 'bank_transaction_id' => 'BANK-77', 'paid_at' => now(),
    ]);
    orderPage()->assertSee('BANK-77')->assertActionHidden('markRefunded');

    $this->actingAs($this->manager, 'web');
    orderPage()->assertActionVisible('markRefunded')->callAction('markRefunded');
    expect($payment->refresh()->status)->toBe(ShopPaymentStatus::Refunded);
    orderPage()->assertActionHidden('markRefunded');
});

it('finds orders by the customer\'s name or phone, and by delivery', function () {
    $other = placedShopOrder(['customer' => ['name' => 'Karim', 'phone' => '01811000000']]);
    app(FulfilSalesOrder::class)($other, $this->manager);
    $this->actingAs($this->staff, 'web');

    Livewire::test(ListSalesOrders::class)
        ->searchTable('rahim')->assertCanSeeTableRecords([$this->order])->assertCanNotSeeTableRecords([$other])
        ->searchTable('01811-000000')->assertCanSeeTableRecords([$other])->assertCanNotSeeTableRecords([$this->order])
        ->searchTable($this->order->number)->assertCanSeeTableRecords([$this->order])->assertCanNotSeeTableRecords([$other])
        ->searchTable('')
        ->filterTable('delivery', 'shipped')->assertCanSeeTableRecords([$other])->assertCanNotSeeTableRecords([$this->order]);
});

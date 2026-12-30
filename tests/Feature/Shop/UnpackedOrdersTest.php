<?php

use App\Actions\Sales\CancelUnpackedShopOrder;
use App\Actions\Sales\FulfilSalesOrder;
use App\Actions\Sales\RecordSalesPayment;
use App\Actions\Sales\UpdateDelivery;
use App\Enums\CompanyRole;
use App\Enums\DeliveryStatus;
use App\Enums\PaymentKind;
use App\Enums\SalesOrderStatus;
use App\Filament\App\Pages\ManageStorefront;
use App\Filament\App\Resources\SalesOrders\Pages\ViewSalesOrder;
use App\Models\SalesOrder;
use App\Models\Storefront;
use App\Notifications\ShopOrderNotification;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    Storage::fake('public');
    Notification::fake();
    $this->company = shopWithOrders();
    $this->manager = memberWith($this->company, CompanyRole::Manager);
    $this->order = placedShopOrder();
});

function cancelUnpacked(): void
{
    useCompany(null);
    test()->artisan('shop:cancel-unpacked')->assertSuccessful();
    useCompany(test()->company);
}

it('cancels a cash order nobody packed in three days, and tells the staff', function () {
    $cashier = memberWith($this->company, CompanyRole::Cashier);
    $this->travelTo($this->order->created_at->addDays(3)->subMinute());
    cancelUnpacked();
    expect($this->order->refresh()->status)->toBe(SalesOrderStatus::Confirmed)->and(teaLeft())->toBe('8.000');

    $this->travel(2)->minutes();
    cancelUnpacked();
    expect($this->order->refresh())->status->toBe(SalesOrderStatus::Cancelled)->cancelled_by->toBeNull()
        ->and(teaLeft())->toBe('10.000')
        ->and(api($this->token)->getJson('/api/v1/shop/orders/'.$this->order->id)->assertOk()->json('data.status'))->toBe('cancelled');

    $unpacked = fn (ShopOrderNotification $notice): bool => $notice->message === ShopOrderNotification::UNPACKED;
    Notification::assertSentTo($this->manager, ShopOrderNotification::class, $unpacked);
    expect(Notification::sent($cashier, ShopOrderNotification::class, $unpacked))->toBeEmpty();

    // Once.
    cancelUnpacked();
    expect(Notification::sent($this->manager, ShopOrderNotification::class, $unpacked))->toHaveCount(1);
});

it('leaves orders alone that are on their way or paid', function (Closure $handled) {
    $handled($this->order, $this->manager);
    $status = $this->order->refresh()->status;

    $this->travel(30)->days();
    cancelUnpacked();
    expect($this->order->refresh()->status)->toBe($status);
})->with([
    'packed' => [fn (SalesOrder $order) => app(UpdateDelivery::class)($order, DeliveryStatus::Packed, [])],
    'shipped' => [fn (SalesOrder $order, $user) => app(FulfilSalesOrder::class)($order, $user)],
    'partly paid' => [fn (SalesOrder $order, $user) => app(RecordSalesPayment::class)($order, $user, PaymentKind::Payment, ['amount' => '50', 'method' => 'cash'])],
]);

it('starts the days again when staff take a parcel back to pending', function () {
    app(UpdateDelivery::class)($this->order, DeliveryStatus::Packed, []);
    $this->travel(5)->days();
    app(UpdateDelivery::class)($this->order->refresh(), DeliveryStatus::Pending, []);

    cancelUnpacked();
    expect($this->order->refresh()->status)->toBe(SalesOrderStatus::Confirmed);

    $this->travel(73)->hours();
    cancelUnpacked();
    expect($this->order->refresh()->status)->toBe(SalesOrderStatus::Cancelled);
});

it('follows each shop\'s own number of days', function (?int $days, int $after, SalesOrderStatus $status) {
    Storefront::current()->update(['cod_cancel_days' => $days]);

    $this->travel($after)->days();
    cancelUnpacked();
    expect($this->order->refresh()->status)->toBe($status);
})->with([
    'one day' => [1, 1, SalesOrderStatus::Cancelled],
    'a week, not over' => [7, 6, SalesOrderStatus::Confirmed],
    'a week' => [7, 7, SalesOrderStatus::Cancelled],
    'never' => [null, 300, SalesOrderStatus::Confirmed],
]);

it('looks again before cancelling, in case it was packed meanwhile', function () {
    $this->travel(4)->days();
    $seen = SalesOrder::query()->with('delivery')->findOrFail($this->order->id);
    app(UpdateDelivery::class)($this->order, DeliveryStatus::Packed, []);

    expect(app(CancelUnpackedShopOrder::class)($seen))->toBeFalse()
        ->and($this->order->refresh()->status)->toBe(SalesOrderStatus::Confirmed);
});

it('lets the shop set the days, and shows until when to pack', function () {
    $this->actingAs($this->manager, 'web');
    inAppPanel($this->company);

    $page = fn () => Livewire::test(ViewSalesOrder::class, ['record' => $this->order->getRouteKey()])->assertOk();
    $until = $this->order->created_at->addDays(3)->timezone($this->company->timezone)->translatedFormat('j M Y, H:i');
    $page()->assertSee(__('shop.order.pack_by', ['time' => $until]));

    Livewire::test(ManageStorefront::class)
        ->assertSchemaStateSet(['cod_cancel_days' => 3])
        ->fillForm(['cod_cancel_days' => 0])->call('save')->assertHasFormErrors(['cod_cancel_days'])
        ->fillForm(['cod_cancel_days' => 61])->call('save')->assertHasFormErrors(['cod_cancel_days'])
        ->fillForm(['cod_cancel_days' => 5])->call('save')->assertHasNoFormErrors();
    expect(Storefront::current()->cod_cancel_days)->toBe(5);

    Livewire::test(ManageStorefront::class)->fillForm(['cod_cancel_days' => null])->call('save')->assertHasNoFormErrors();
    expect(Storefront::current()->cod_cancel_days)->toBeNull();
    $page()->assertDontSee('Cancelled automatically');
});

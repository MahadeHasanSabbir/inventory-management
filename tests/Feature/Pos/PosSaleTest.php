<?php

use App\Actions\Pos\ClosePosSession;
use App\Actions\Pos\CompletePosSale;
use App\Actions\Pos\OpenPosSession;
use App\Actions\Pos\PosException;
use App\Actions\Sales\SalesException;
use App\Enums\CompanyRole;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\SalesChannel;
use App\Enums\SalesOrderStatus;
use App\Enums\SerialStatus;
use App\Enums\TrackingMode;
use App\Models\Batch;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\PosRegister;
use App\Models\PosSession;
use App\Models\SalesOrder;
use App\Models\SerialNumber;
use App\Models\TaxRate;
use App\Models\Warehouse;
use App\Support\Money\MoneyFormatter;
use Brick\Money\Money;

beforeEach(function () {
    [$this->company, $this->cashier] = companyWithMember(CompanyRole::Cashier, ['base_currency' => 'BDT']);
    useCompany($this->company);
    $this->actingAs($this->cashier);
    $this->shop = Warehouse::factory()->create(['name' => 'Shop', 'is_default' => true]);
    $this->register = PosRegister::factory()->create(['name' => 'Till 1', 'warehouse_id' => $this->shop->id]);
    $this->session = app(OpenPosSession::class)($this->register, $this->cashier, '500');
});

/**
 * Ring up a sale in the test session.
 *
 * @param  list<array<string, mixed>>  $lines
 * @param  list<array<string, mixed>>  $payments
 */
function ringUp(array $lines, array $payments, ?string $key = null, ?PosSession $session = null): SalesOrder
{
    return app(CompletePosSale::class)($session ?? test()->session, test()->cashier, $lines, $payments, key: $key);
}

it('opens a session with the cash float in the base currency', function () {
    expect($this->session->currency)->toBe('BDT')
        ->and($this->session->opening_cash->isEqualTo(Money::of('500', 'BDT')))->toBeTrue()
        ->and($this->session->number)->toStartWith('POS-')
        ->and($this->session->isOpen())->toBeTrue();
});

it('keeps one open session per register and per cashier', function () {
    $other = memberWith($this->company, CompanyRole::Cashier);
    $second = PosRegister::factory()->create(['warehouse_id' => $this->shop->id]);

    expect(fn () => app(OpenPosSession::class)($this->register, $other, '0'))
        ->toThrow(PosException::class, __('pos.errors.register_busy', ['register' => 'Till 1', 'cashier' => $this->cashier->name]))
        ->and(fn () => app(OpenPosSession::class)($second, $this->cashier, '0'))
        ->toThrow(PosException::class, __('pos.errors.already_open', ['register' => 'Till 1']));

    $inactive = PosRegister::factory()->inactive()->create(['warehouse_id' => $this->shop->id]);
    expect(fn () => app(OpenPosSession::class)($inactive, $other, '0'))->toThrow(PosException::class);
});

it('sells at catalog prices with tax and a line discount, ships the goods and takes cash', function () {
    $vat = TaxRate::factory()->create(['rate' => '5']);
    $soap = stockItem(variant: ['price' => '100', 'barcode' => '8901']);
    $soap->product->update(['tax_rate_id' => $vat->id]);
    receiveStock($soap, $this->shop, '10');

    // 3 × 100 = 300, less 10% = 270, plus 5% tax = 13.50: 283.50.
    $order = ringUp(
        [['variant_id' => $soap->id, 'quantity' => '3', 'discount_rate' => '10', 'unit_price' => '1']],
        [['method' => 'cash', 'amount' => '283.50', 'tendered' => '500']],
    );

    expect($order->channel)->toBe(SalesChannel::Pos)
        ->and($order->pos_session_id)->toBe($this->session->id)
        ->and($order->warehouse_id)->toBe($this->shop->id)
        ->and($order->status)->toBe(SalesOrderStatus::Completed)
        ->and($order->payment_status)->toBe(PaymentStatus::Paid)
        ->and((string) $order->total->getAmount())->toBe('283.50')
        ->and(levelOf($soap, $this->shop))->toBe('7.000')
        ->and(Invoice::query()->where('sales_order_id', $order->id)->exists())->toBeTrue();

    $item = $order->items()->sole();
    expect($item->unit_price)->toBe('100.000000')
        ->and($item->unit_cost)->toBe('60.000000');

    $payment = $order->payments()->sole();
    expect($payment->pos_session_id)->toBe($this->session->id)
        ->and((string) $payment->change()?->getAmount())->toBe('216.50');

    expect((string) $this->session->expectedCash()->getAmount())->toBe('783.50');
});

it('lets a cashier take at most 10% off, and a manager more', function (CompanyRole $role, string $discount, bool $allowed) {
    $soap = stockItem(variant: ['price' => '100']);
    receiveStock($soap, $this->shop, '5');
    $user = memberWith($this->company, $role);
    $register = PosRegister::factory()->create(['warehouse_id' => $this->shop->id]);
    $session = app(OpenPosSession::class)($register, $user, '0');
    $total = (string) (100 - (float) $discount);
    $sell = fn () => app(CompletePosSale::class)(
        $session, $user, [['variant_id' => $soap->id, 'quantity' => '1', 'discount_rate' => $discount]],
        $discount === '100' ? [] : [['method' => 'cash', 'amount' => $total]],
    );

    if ($allowed) {
        expect($sell()->total->getAmount()->isEqualTo($total))->toBeTrue();
    } else {
        expect($sell)->toThrow(PosException::class, __('pos.errors.discount_limit', ['max' => 10]));
        expect(levelOf($soap, $this->shop))->toBe('5.000')->and(SalesOrder::query()->count())->toBe(0);
    }
})->with([
    'cashier at the limit' => [CompanyRole::Cashier, '10', true],
    'cashier just over it' => [CompanyRole::Cashier, '10.0001', false],
    'cashier giving it away' => [CompanyRole::Cashier, '100', false],
    'staff at the till' => [CompanyRole::Staff, '11', false],
    'manager' => [CompanyRole::Manager, '50', true],
    'owner' => [CompanyRole::Owner, '50', true],
]);

it('splits payment between methods and refuses payments that do not add up, before any stock moves', function () {
    $tea = stockItem(variant: ['price' => '250']);
    receiveStock($tea, $this->shop, '5');

    expect(fn () => ringUp([['variant_id' => $tea->id, 'quantity' => '2']], [['method' => 'cash', 'amount' => '400']]))
        ->toThrow(PosException::class, __('pos.errors.payment_mismatch', ['paid' => MoneyFormatter::format(Money::of('400', 'BDT')), 'total' => MoneyFormatter::format(Money::of('500', 'BDT'))]));

    expect(levelOf($tea, $this->shop))->toBe('5.000')
        ->and(SalesOrder::query()->count())->toBe(0);

    $order = ringUp([['variant_id' => $tea->id, 'quantity' => '2']], [
        ['method' => 'card', 'amount' => '300', 'reference' => 'SLIP-77'],
        ['method' => PaymentMethod::Cash, 'amount' => '200', 'tendered' => '200'],
    ]);

    expect($order->status)->toBe(SalesOrderStatus::Completed)
        ->and($this->session->takingsByMethod())->toHaveKeys(['cash', 'card'])
        ->and((string) $this->session->takingsByMethod()['card']->getAmount())->toBe('300.00');
});

it('refuses cash received below the amount', function () {
    $tea = stockItem(variant: ['price' => '250']);
    receiveStock($tea, $this->shop, '5');

    expect(fn () => ringUp([['variant_id' => $tea->id, 'quantity' => '1']], [['method' => 'cash', 'amount' => '250', 'tendered' => '200']]))
        ->toThrow(SalesException::class, __('sales.errors.tendered_short', ['amount' => MoneyFormatter::format(Money::of('250', 'BDT'))]))
        ->and(levelOf($tea, $this->shop))->toBe('5.000');
});

it('sells serial units by their serial numbers and batch items first-expiry-first-out', function () {
    $phone = stockItem(TrackingMode::Serial, ['price' => '15000']);
    receiveStock($phone, $this->shop, '2', serials: ['IMEI-1', 'IMEI-2']);
    $milk = stockItem(TrackingMode::Batch, ['price' => '90']);
    $soon = Batch::factory()->for($milk, 'variant')->create(['lot_number' => 'SOON', 'expires_on' => today()->addDays(5)]);
    $later = Batch::factory()->for($milk, 'variant')->create(['lot_number' => 'LATER', 'expires_on' => today()->addDays(60)]);
    receiveStock($milk, $this->shop, '3', $later);
    receiveStock($milk, $this->shop, '3', $soon);

    ringUp([
        ['variant_id' => $phone->id, 'serials' => ['IMEI-2']],
        ['variant_id' => $milk->id, 'quantity' => '2'],
    ], [['method' => 'mobile', 'amount' => '15180']]);

    expect(SerialNumber::query()->where('serial', 'IMEI-2')->value('status'))->toBe(SerialStatus::Sold)
        ->and(SerialNumber::query()->where('serial', 'IMEI-1')->value('status'))->toBe(SerialStatus::InStock)
        ->and(levelOf($milk, $this->shop, $soon))->toBe('1.000')
        ->and(levelOf($milk, $this->shop, $later))->toBe('3.000');
});

it('rings a cart up once when it is submitted twice', function () {
    $tea = stockItem(variant: ['price' => '250']);
    receiveStock($tea, $this->shop, '5');
    $lines = [['variant_id' => $tea->id, 'quantity' => '1']];
    $payments = [['method' => 'cash', 'amount' => '250']];

    $first = ringUp($lines, $payments, 'cart-1');
    $second = ringUp($lines, $payments, 'cart-1');

    expect($second->id)->toBe($first->id)
        ->and(levelOf($tea, $this->shop))->toBe('4.000')
        ->and(SalesOrder::query()->count())->toBe(1);
});

it('sells only in the cashier\'s own open session', function () {
    $tea = stockItem(variant: ['price' => '250']);
    receiveStock($tea, $this->shop, '5');
    $sale = [[['variant_id' => $tea->id, 'quantity' => '1']], [['method' => 'cash', 'amount' => '250']]];

    $other = memberWith($this->company, CompanyRole::Cashier);
    expect(fn () => app(CompletePosSale::class)($this->session, $other, ...$sale))
        ->toThrow(PosException::class, __('pos.errors.not_your_session'));

    app(ClosePosSession::class)($this->session, $this->cashier, '500');
    expect(fn () => ringUp(...$sale))->toThrow(PosException::class, __('pos.errors.session_closed'));

    expect(fn () => ringUp([], []))->toThrow(PosException::class);
});

it('closes a session with the cash counted against the cash expected', function () {
    $tea = stockItem(variant: ['price' => '250']);
    receiveStock($tea, $this->shop, '5');
    ringUp([['variant_id' => $tea->id, 'quantity' => '2']], [['method' => 'cash', 'amount' => '500']]);
    ringUp([['variant_id' => $tea->id, 'quantity' => '1']], [['method' => 'card', 'amount' => '250']]);

    $closed = app(ClosePosSession::class)($this->session, $this->cashier, '990', 'Short 10');

    expect($closed->isOpen())->toBeFalse()
        ->and((string) $closed->expected_cash?->getAmount())->toBe('1000.00')
        ->and((string) $closed->counted_cash?->getAmount())->toBe('990.00')
        ->and((string) $closed->cashDifference()?->getAmount())->toBe('-10.00')
        ->and($closed->closing_note)->toBe('Short 10')
        ->and(fn () => app(ClosePosSession::class)($closed, $this->cashier, '990'))->toThrow(PosException::class);
});

it('refuses a customer of another company', function () {
    $soap = stockItem(variant: ['price' => '100']);
    receiveStock($soap, $this->shop, '5');
    useCompany(Company::factory()->create());
    $foreign = Customer::factory()->create();
    useCompany($this->company);

    $sell = fn (int $customerId): SalesOrder => app(CompletePosSale::class)(
        $this->session, $this->cashier, [['variant_id' => $soap->id, 'quantity' => '1']], [['method' => 'cash', 'amount' => '100']], $customerId,
    );

    expect(fn () => $sell($foreign->id))->toThrow(PosException::class, __('pos.errors.customer_not_found'))
        ->and(SalesOrder::query()->count())->toBe(0);

    $own = Customer::factory()->create();
    expect($sell($own->id)->customer_id)->toBe($own->id);
});

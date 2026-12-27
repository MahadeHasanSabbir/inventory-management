<?php

namespace App\Actions\Pos;

use App\Actions\Sales\ConfirmSalesOrder;
use App\Actions\Sales\FulfilSalesOrder;
use App\Actions\Sales\RecordSalesPayment;
use App\Enums\PaymentKind;
use App\Enums\PaymentMethod;
use App\Enums\SalesChannel;
use App\Enums\TrackingMode;
use App\Models\Company;
use App\Models\Customer;
use App\Models\PosSession;
use App\Models\ProductVariant;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\SerialNumber;
use App\Models\User;
use App\Support\Inventory\Quantity;
use App\Support\Money\EnteredAmount;
use App\Support\Money\MoneyFormatter;
use App\Support\Percent;
use App\Support\Tenancy\CurrentCompany;
use Brick\Math\BigDecimal;
use Brick\Money\Money;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Rings up a sale at the till: the goods leave the register's warehouse at
 * once and the customer pays in full. It is recorded as an ordinary sales
 * order (channel pos), confirmed, shipped and paid in one step, so stock,
 * profit, invoices and returns work as for any other order.
 *
 * Prices and tax come from the catalog; the cashier may give a discount per
 * line, up to MAX_DISCOUNT without the pos.discount permission. Payments may be split between methods; cash may be tendered above
 * its amount (the difference is change).
 *
 * The cart's key makes the sale safe to submit twice: the second submit
 * gets the first sale back.
 */
final class CompletePosSale
{
    /** The most a cashier can take off a line, in percent. */
    public const int MAX_DISCOUNT = 10;

    public function __construct(
        private readonly ConfirmSalesOrder $confirm,
        private readonly FulfilSalesOrder $fulfil,
        private readonly RecordSalesPayment $recordPayment,
    ) {}

    /**
     * @param  list<array{variant_id: int, quantity?: string|int|null, discount_rate?: string|int|null, serials?: list<string>|null}>  $lines
     * @param  list<array{method: PaymentMethod|string, amount: string|int, tendered?: string|int|null, reference?: string|null}>  $payments
     */
    public function __invoke(
        PosSession $session,
        User $user,
        array $lines,
        array $payments,
        ?int $customerId = null,
        ?string $key = null,
    ): SalesOrder {
        if (($existing = $this->alreadyRungUp($session, $key)) !== null) {
            return $existing;
        }

        try {
            return DB::transaction(fn (): SalesOrder => $this->ringUp($session, $user, $lines, $payments, $customerId, $key));
        } catch (UniqueConstraintViolationException $exception) {
            // The same cart submitted twice at the same moment: the other request made the sale.
            return $this->alreadyRungUp($session, $key) ?? throw $exception;
        }
    }

    /**
     * The most this user can take off a line, in percent.
     */
    public static function maxDiscount(User $user, Company $company): int
    {
        return $user->hasCompanyPermission($company, 'pos.discount') ? 100 : self::MAX_DISCOUNT;
    }

    /**
     * A database lookup: another request may have made the sale since the last call.
     *
     * @phpstan-impure
     */
    private function alreadyRungUp(PosSession $session, ?string $key): ?SalesOrder
    {
        // Looked up like the unique index (per company), then checked to be this till's sale.
        $order = blank($key) ? null : SalesOrder::query()->where('idempotency_key', $key)->first();

        if ($order !== null && $order->pos_session_id !== $session->id) {
            throw PosException::because('key_reused');
        }

        return $order;
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @param  list<array<string, mixed>>  $payments
     */
    private function ringUp(PosSession $session, User $user, array $lines, array $payments, ?int $customerId, ?string $key): SalesOrder
    {
        $session = PosSession::query()->with('register')->lockForUpdate()->findOrFail($session->id);

        if (! $session->isOpen()) {
            throw PosException::because('session_closed');
        }

        if ($session->opened_by !== $user->id) {
            throw PosException::because('not_your_session');
        }

        $company = app(CurrentCompany::class)->require();

        // Sold in the session's currency, which was the base currency when it opened.
        if ($session->currency !== $company->base_currency) {
            throw PosException::because('currency_changed');
        }

        if ($lines === []) {
            throw PosException::because('empty_cart');
        }

        // The id comes from the browser; only this company's customers are found.
        if ($customerId !== null && Customer::query()->whereKey($customerId)->doesntExist()) {
            throw PosException::because('customer_not_found');
        }

        $variants = ProductVariant::query()->with('product.taxRate')
            ->whereKey(array_map(fn (array $line): int => (int) $line['variant_id'], $lines))
            ->get()
            ->keyBy('id');

        $order = SalesOrder::query()->forceCreate([
            'customer_id' => $customerId,
            'warehouse_id' => $session->register->warehouse_id,
            'channel' => SalesChannel::Pos,
            'pos_session_id' => $session->id,
            'currency' => $session->currency,
            'exchange_rate' => '1',
            'ordered_on' => $company->today()->toDateString(),
            'idempotency_key' => blank($key) ? null : $key,
            'created_by' => $user->id,
        ]);

        $serials = [];
        $items = [];
        $maxDiscount = self::maxDiscount($user, $company);

        foreach ($lines as $line) {
            $variant = $variants->get((int) $line['variant_id']) ?? throw PosException::because('item_not_found');
            $lineSerials = SerialNumber::normaliseList($line['serials'] ?? []);

            // A serial item sells one unit per serial scanned.
            $quantity = $variant->product->tracking_mode === TrackingMode::Serial && $lineSerials !== []
                ? BigDecimal::of(count($lineSerials))
                : Quantity::parse($line['quantity'] ?? null);
            $discount = Percent::parse($line['discount_rate'] ?? null) ?? throw PosException::because('invalid_discount');

            if ($discount->isGreaterThan($maxDiscount)) {
                throw PosException::because('discount_limit', ['max' => $maxDiscount]);
            }

            $item = $order->items()->save(SalesOrderItem::fromCatalog($variant, $quantity, $discount));
            $serials[$item->id] = $lineSerials;
            $items[] = $item;
        }

        // Checked before any stock moves; confirming works the totals out and saves them.
        $takings = $this->payments($payments, SalesOrder::sumLines($items, $order->currency)['total']);

        ($this->confirm)($order, $user);
        ($this->fulfil)($order, $user, $serials);

        foreach ($takings as $payment) {
            ($this->recordPayment)($order, $user, PaymentKind::Payment, [...$payment, 'pos_session_id' => $session->id]);
        }

        return $order->refresh();
    }

    /**
     * The payments, checked to add up to the total exactly.
     *
     * @param  list<array<string, mixed>>  $payments
     * @return list<array{method: PaymentMethod, amount: Money, tendered: string|int|null, reference: string|null}>
     */
    private function payments(array $payments, Money $total): array
    {
        $currency = $total->getCurrency()->getCurrencyCode();
        $paid = Money::zero($currency);
        $parsed = [];

        foreach ($payments as $payment) {
            $method = $payment['method'] instanceof PaymentMethod ? $payment['method'] : PaymentMethod::from((string) $payment['method']);
            $amount = EnteredAmount::parse($payment['amount'] ?? null, $currency) ?? throw PosException::because('invalid_amount');
            $paid = $paid->plus($amount);
            // Cash received is checked by RecordSalesPayment.
            $parsed[] = ['method' => $method, 'amount' => $amount, 'tendered' => $payment['tendered'] ?? null, 'reference' => $payment['reference'] ?? null];
        }

        if (! $paid->isEqualTo($total)) {
            throw PosException::because('payment_mismatch', [
                'paid' => MoneyFormatter::format($paid),
                'total' => MoneyFormatter::format($total),
            ]);
        }

        return $parsed;
    }
}

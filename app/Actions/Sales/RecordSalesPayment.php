<?php

namespace App\Actions\Sales;

use App\Enums\PaymentKind;
use App\Enums\PaymentMethod;
use App\Models\PosSession;
use App\Models\SalesOrder;
use App\Models\SalesPayment;
use App\Models\User;
use App\Support\Money\EnteredAmount;
use App\Support\Money\MoneyFormatter;
use App\Support\Tenancy\CurrentCompany;
use Brick\Money\Money;
use Illuminate\Support\Facades\DB;

/**
 * Records money taken for an order (up to what is still owed), or paid back
 * to the customer (up to what can be refunded). The order updates its payment
 * status; a shipped order that is settled becomes completed.
 */
final class RecordSalesPayment
{
    /**
     * Taken at a till: pos_session_id is the order's own till session (still open), and
     * tendered the cash handed over for a cash payment, at least its amount.
     *
     * @param  User|null  $user  null when the payment gateway confirmed it
     * @param  array{amount: Money|string|int, method: PaymentMethod|string, paid_on?: string|null, reference?: string|null, note?: string|null, pos_session_id?: int|null, tendered?: Money|string|int|null}  $data
     */
    public function __invoke(SalesOrder $order, ?User $user, PaymentKind $kind, array $data): SalesPayment
    {
        return DB::transaction(function () use ($order, $user, $kind, $data): SalesPayment {
            $order = SalesOrder::query()->lockForUpdate()->findOrFail($order->id);

            if (! $order->status->acceptsPayments()) {
                throw SalesException::because('payments_not_accepted');
            }

            $amount = EnteredAmount::parse($data['amount'], $order->currency) ?? throw SalesException::because('invalid_amount');
            $limit = $kind === PaymentKind::Payment ? $order->balance() : $order->refundable();

            if ($amount->isGreaterThan($limit)) {
                throw SalesException::because($kind === PaymentKind::Payment ? 'overpayment' : 'refund_too_much', [
                    'amount' => MoneyFormatter::format($limit->isNegative() ? Money::zero($order->currency) : $limit),
                ]);
            }

            $method = $data['method'] instanceof PaymentMethod ? $data['method'] : PaymentMethod::from($data['method']);
            $tendered = $this->tendered($data['tendered'] ?? null, $method, $amount);
            $sessionId = $this->tillSession($data['pos_session_id'] ?? null, $order);

            $payment = SalesPayment::query()->forceCreate([
                'sales_order_id' => $order->id,
                'kind' => $kind,
                'method' => $method,
                'currency' => $order->currency,
                'amount' => $amount,
                'tendered' => $tendered,
                'pos_session_id' => $sessionId,
                'base_amount' => $order->toBase($amount),
                'paid_on' => filled($data['paid_on'] ?? null) ? $data['paid_on'] : app(CurrentCompany::class)->require()->today()->toDateString(),
                'reference' => filled($data['reference'] ?? null) ? trim((string) $data['reference']) : null,
                'note' => filled($data['note'] ?? null) ? $data['note'] : null,
                'created_by' => $user?->id,
            ]);

            $order->paid_total = $kind === PaymentKind::Payment ? $order->paid_total->plus($amount) : $order->paid_total->minus($amount);
            $order->save();

            // An online order with money in it no longer cancels itself.
            $delivery = $order->shopDelivery();

            if ($kind === PaymentKind::Payment && $delivery?->awaitsPayment()) {
                $delivery->update(['payment_expires_at' => null]);
            }

            return $payment;
        });
    }

    /**
     * Cash handed over for a cash payment (the rest is change); null otherwise.
     */
    private function tendered(Money|string|int|null $value, PaymentMethod $method, Money $amount): ?Money
    {
        if ($method !== PaymentMethod::Cash || blank($value)) {
            return null;
        }

        $tendered = EnteredAmount::parse($value, $amount->getCurrency()->getCurrencyCode()) ?? throw SalesException::because('invalid_amount');

        return $tendered->isLessThan($amount)
            ? throw SalesException::because('tendered_short', ['amount' => MoneyFormatter::format($amount)])
            : $tendered;
    }

    /**
     * The till session the money went into the drawer of: the order's own, while it is open.
     */
    private function tillSession(?int $sessionId, SalesOrder $order): ?int
    {
        if ($sessionId === null) {
            return null;
        }

        if ($sessionId !== $order->pos_session_id || ! PosSession::query()->open()->whereKey($sessionId)->exists()) {
            throw SalesException::because('till_session_closed');
        }

        return $sessionId;
    }
}

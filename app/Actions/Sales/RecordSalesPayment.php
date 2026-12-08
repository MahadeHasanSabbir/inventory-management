<?php

namespace App\Actions\Sales;

use App\Enums\PaymentKind;
use App\Enums\PaymentMethod;
use App\Models\SalesOrder;
use App\Models\SalesPayment;
use App\Models\User;
use App\Support\Money\MoneyFormatter;
use App\Support\Tenancy\CurrentCompany;
use Brick\Math\Exception\MathException;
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
     * @param  array{amount: string|int, method: PaymentMethod|string, paid_on?: string|null, reference?: string|null, note?: string|null}  $data
     */
    public function __invoke(SalesOrder $order, User $user, PaymentKind $kind, array $data): SalesPayment
    {
        return DB::transaction(function () use ($order, $user, $kind, $data): SalesPayment {
            $order = SalesOrder::query()->lockForUpdate()->findOrFail($order->id);

            if (! $order->status->acceptsPayments()) {
                throw SalesException::because('payments_not_accepted');
            }

            $amount = $this->amount($data['amount'], $order->currency);
            $limit = $kind === PaymentKind::Payment ? $order->balance() : $order->refundable();

            if ($amount->isGreaterThan($limit)) {
                throw SalesException::because($kind === PaymentKind::Payment ? 'overpayment' : 'refund_too_much', [
                    'amount' => MoneyFormatter::format($limit->isNegative() ? Money::zero($order->currency) : $limit),
                ]);
            }

            $payment = SalesPayment::query()->forceCreate([
                'sales_order_id' => $order->id,
                'kind' => $kind,
                'method' => $data['method'] instanceof PaymentMethod ? $data['method'] : PaymentMethod::from($data['method']),
                'currency' => $order->currency,
                'amount' => $amount,
                'base_amount' => $order->toBase($amount),
                'paid_on' => filled($data['paid_on'] ?? null) ? $data['paid_on'] : app(CurrentCompany::class)->require()->today()->toDateString(),
                'reference' => filled($data['reference'] ?? null) ? trim((string) $data['reference']) : null,
                'note' => filled($data['note'] ?? null) ? $data['note'] : null,
                'created_by' => $user->id,
            ]);

            $order->paid_total = $kind === PaymentKind::Payment ? $order->paid_total->plus($amount) : $order->paid_total->minus($amount);
            $order->save();

            return $payment;
        });
    }

    private function amount(string|int $value, string $currency): Money
    {
        try {
            $amount = Money::of(trim((string) $value), $currency);
        } catch (MathException) {
            throw SalesException::because('invalid_amount');
        }

        return $amount->isPositive() ? $amount : throw SalesException::because('invalid_amount');
    }
}

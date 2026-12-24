<?php

namespace App\Services\Shop;

use App\Actions\Sales\RecordSalesPayment;
use App\Enums\PaymentKind;
use App\Enums\PaymentMethod;
use App\Enums\SalesOrderStatus;
use App\Enums\ShopPaymentMethod;
use App\Enums\ShopPaymentStatus;
use App\Models\SalesOrder;
use App\Models\ShopPayment;
use App\Models\Storefront;
use App\Support\Payments\SslCommerz;
use App\Support\Tenancy\CurrentCompany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Online payments of the shop's orders, through the company's own SSLCommerz
 * store. Money counts only once SSLCommerz's validation API confirms it.
 */
final class ShopPayments
{
    /** Visits to the payment page one order can have; each one open is asked about later. */
    public const int MAX_VISITS = 10;

    /**
     * Stores SSLCommerz didn't answer for, so one that is down is waited for once.
     *
     * @var array<string, true>
     */
    private array $silent = [];

    public function __construct(
        private readonly RecordSalesPayment $record,
        private readonly ShopNotices $notices,
        private readonly CurrentCompany $current,
    ) {}

    /**
     * Open the payment page for an order: its address.
     *
     * @param  string  $returnUrl  where the visitor goes afterwards; already checked to be the shop's
     *
     * @throws ShopException when the order can't be paid online (now)
     */
    public function start(SalesOrder $order, string $returnUrl): string
    {
        $this->ensurePayable($order);
        // An earlier visit may have been paid without us hearing of it.
        $this->check($order);
        $order->refresh();
        $this->ensurePayable($order);

        $shop = Storefront::current();

        if (! $shop?->takes(ShopPaymentMethod::SslCommerz) || ! SslCommerz::accepts($order->balance()) || $order->shopPayments()->count() >= self::MAX_VISITS) {
            throw ShopException::because('payment_unavailable');
        }

        $payment = $order->shopPayments()->create([
            'transaction_id' => (string) Str::ulid(),
            'status' => ShopPaymentStatus::Pending,
            'currency' => $order->currency,
            'amount' => $order->balance(),
            'return_url' => $returnUrl,
            'store_id' => $shop->sslcommerz_store_id,
            'is_sandbox' => $shop->sslcommerz_sandbox,
        ]);
        $url = SslCommerz::forShop($shop)->openSession($this->session($payment, $order, $shop));

        if ($url === null) {
            $payment->forceFill(['status' => ShopPaymentStatus::Failed])->save();

            throw ShopException::because('payment_unavailable');
        }

        return $url;
    }

    /**
     * Ask SSLCommerz about an order's open payments, for when its notice is
     * late or lost. False when it couldn't tell.
     */
    public function check(SalesOrder $order): bool
    {
        foreach ($order->shopPayments()->where('status', ShopPaymentStatus::Pending)->latest('id')->get() as $payment) {
            if (! $this->checkPayment($payment)) {
                return false;
            }
        }

        return true;
    }

    public function checkPayment(ShopPayment $payment): bool
    {
        $store = $payment->company_id.':'.$payment->store_id;

        if (isset($this->silent[$store])) {
            return false;
        }

        $ids = $this->gateway($payment)?->validationIds($payment->transaction_id);
        $payment->forceFill(['checked_at' => now()])->save();

        if ($ids === null) {
            $this->silent[$store] = true;

            return false;
        }

        foreach ($ids as $id) {
            if ($this->confirm($payment, $id) === null) {
                return false;
            }
        }

        return true;
    }

    /**
     * Check a payment SSLCommerz or a browser told us about, and count it if
     * it is real.
     *
     * @return bool|null whether it was paid; null when SSLCommerz couldn't be asked
     */
    public function confirm(ShopPayment $payment, string $validationId): ?bool
    {
        if ($payment->status !== ShopPaymentStatus::Pending) {
            return $payment->paid_at !== null;
        }

        $validation = $this->gateway($payment)?->validate($validationId);

        if ($validation === null) {
            return null;
        }

        if (! SslCommerz::pays($validation, $payment->transaction_id, $payment->amount)) {
            return false;
        }

        $this->settle($payment, $validationId, $validation);

        return true;
    }

    /**
     * Staff sent back a payment the order could not take (in SSLCommerz's own panel).
     */
    public function markRefunded(ShopPayment $payment): void
    {
        DB::transaction(function () use ($payment): void {
            $payment = ShopPayment::query()->lockForUpdate()->findOrFail($payment->id);

            if ($payment->status === ShopPaymentStatus::RefundDue) {
                $payment->forceFill(['status' => ShopPaymentStatus::Refunded, 'refunded_at' => now()])->save();
            }
        });
    }

    /**
     * @param  array<string, mixed>  $validation
     */
    private function settle(ShopPayment $payment, string $validationId, array $validation): void
    {
        DB::transaction(function () use ($payment, $validationId, $validation): void {
            // The order first, as everything else that changes one does.
            $order = SalesOrder::query()->lockForUpdate()->findOrFail($payment->sales_order_id);
            $payment->setRawAttributes(ShopPayment::query()->lockForUpdate()->findOrFail($payment->id)->getAttributes(), true);

            // The notice and the browser often arrive together.
            if ($payment->status !== ShopPaymentStatus::Pending) {
                return;
            }

            $takes = $order->status->acceptsPayments() && $order->balance()->isGreaterThanOrEqualTo($payment->amount);
            $paidWith = $this->text($validation['card_type'] ?? null);

            $payment->forceFill([
                'status' => $takes ? ShopPaymentStatus::Paid : ShopPaymentStatus::RefundDue,
                'validation_id' => $this->text($validationId),
                'bank_transaction_id' => $this->text($validation['bank_tran_id'] ?? null),
                'paid_with' => $paidWith,
                'is_risky' => (string) ($validation['risk_level'] ?? '0') === '1',
                'paid_at' => now(),
            ])->save();
            $payment->setRelation('salesOrder', $order);

            if (! $takes) {
                $this->notices->refundDue($payment);

                return;
            }

            ($this->record)($order, null, PaymentKind::Payment, [
                'amount' => $payment->amount,
                'method' => self::method((string) $paidWith),
                'reference' => $payment->bank_transaction_id ?? $payment->transaction_id,
                'note' => 'SSLCommerz',
            ]);

            // Nothing to pack for test money.
            $payment->is_sandbox ? $this->notices->testPayment($payment) : $this->notices->newOrder($order);

            if ($payment->is_risky) {
                $this->notices->riskyPayment($payment);
            }
        });
    }

    /**
     * @throws ShopException
     */
    private function ensurePayable(SalesOrder $order): void
    {
        $problem = match (true) {
            $order->delivery?->payment_method !== ShopPaymentMethod::SslCommerz => 'payment_unavailable',
            $order->status === SalesOrderStatus::Cancelled => 'order_expired',
            ! $order->balance()->isPositive() => 'already_paid',
            $order->delivery->payment_expires_at?->isFuture() !== true => 'order_expired',
            default => null,
        };

        if ($problem !== null) {
            throw ShopException::because($problem);
        }
    }

    /**
     * @return array<string, string>
     */
    private function session(ShopPayment $payment, SalesOrder $order, Storefront $shop): array
    {
        $delivery = $order->delivery ?? throw ShopException::because('payment_unavailable');
        $short = fn (string $value, int $length = 50): string => Str::limit($value, $length, '');
        // SSLCommerz sends its receipt here, and insists on an address.
        $email = collect([$delivery->email, $shop->email, $this->current->require()->email, config('mail.from.address')])
            ->first(fn (?string $email): bool => filled($email) && strlen($email) <= 50);

        return [
            'total_amount' => (string) $payment->amount->getAmount(),
            'currency' => $payment->currency,
            'tran_id' => $payment->transaction_id,
            'success_url' => $this->url('shop.payments.return', ['result' => 'success']),
            'fail_url' => $this->url('shop.payments.return', ['result' => 'fail']),
            'cancel_url' => $this->url('shop.payments.return', ['result' => 'cancel']),
            'ipn_url' => $this->url('shop.payments.ipn'),
            'cus_name' => $short($delivery->name),
            'cus_email' => (string) $email,
            'cus_phone' => $delivery->phone,
            'cus_add1' => $short($delivery->address),
            'cus_city' => $short($delivery->city),
            'cus_postcode' => 'N/A',
            'cus_country' => 'Bangladesh',
            'shipping_method' => 'NO',
            'num_of_item' => (string) $order->items()->count(),
            'product_name' => $short($shop->name.' '.$order->number, 100),
            'product_category' => 'Online shop',
            'product_profile' => 'general',
        ];
    }

    /**
     * Our public address. Not the request's: the shop's server may call us by an internal one.
     *
     * @param  array<string, string>  $parameters
     */
    private function url(string $route, array $parameters = []): string
    {
        return rtrim((string) config('app.url'), '/').route($route, $parameters, absolute: false);
    }

    /**
     * The store a payment was opened with, also while online payment is
     * switched off: money may still be on its way. Null once the shop has
     * another store, which would say it knows of no such payment.
     */
    private function gateway(ShopPayment $payment): ?SslCommerz
    {
        $shop = Storefront::current();

        return $shop === null
            || blank($shop->sslcommerz_store_id)
            || $shop->sslcommerz_store_id !== $payment->store_id
            || $shop->sslcommerz_sandbox !== $payment->is_sandbox
            ? null
            : SslCommerz::forShop($shop);
    }

    /**
     * From SSLCommerz's name for what was used, like "BKASH-BKash" or "VISA-Dutch Bangla".
     */
    private static function method(string $paidWith): PaymentMethod
    {
        return match (true) {
            Str::contains($paidWith, ['bkash', 'nagad', 'rocket', 'upay', 'mobile'], ignoreCase: true) => PaymentMethod::Mobile,
            Str::contains($paidWith, ['visa', 'master', 'amex', 'card', 'nexus'], ignoreCase: true) => PaymentMethod::Card,
            default => PaymentMethod::Other,
        };
    }

    private function text(mixed $value): ?string
    {
        return is_scalar($value) && filled($value) ? Str::limit((string) $value, 100, '') : null;
    }
}

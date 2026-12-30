<?php

namespace App\Models;

use App\Actions\Sales\SalesException;
use App\Billing\PlanLimits;
use App\Enums\PaymentStatus;
use App\Enums\SalesChannel;
use App\Enums\SalesOrderStatus;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasDocumentNumber;
use App\Models\Concerns\HasExchangeRate;
use App\Models\Concerns\RecordsActivity;
use App\Support\Money\MoneyCast;
use App\Support\Tenancy\CurrentCompany;
use Brick\Math\BigDecimal;
use Brick\Money\Money;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * An order from a customer, in any currency. Editable as a draft; confirming
 * reserves its stock and fixes its lines, customer, warehouse, currency and
 * exchange rate. Fulfilling ships it and issues the invoice.
 *
 * @property int $id
 * @property int $company_id
 * @property string $number
 * @property int|null $customer_id
 * @property int $warehouse_id
 * @property SalesChannel $channel
 * @property int|null $pos_session_id
 * @property SalesOrderStatus $status
 * @property PaymentStatus $payment_status
 * @property string $currency
 * @property string $exchange_rate
 * @property Carbon $ordered_on
 * @property string|null $customer_reference
 * @property string|null $external_ref
 * @property string|null $idempotency_key
 * @property string|null $note
 * @property Money $subtotal
 * @property Money $discount_total
 * @property Money $tax_total
 * @property Money $total
 * @property Money $base_total
 * @property Money $returned_total
 * @property Money $paid_total
 * @property Carbon|null $confirmed_at
 * @property int|null $confirmed_by
 * @property Carbon|null $fulfilled_at
 * @property int|null $fulfilled_by
 * @property Carbon|null $cancelled_at
 * @property int|null $cancelled_by
 * @property int|null $created_by
 * @property-read Customer|null $customer
 * @property-read Warehouse $warehouse
 * @property-read Invoice|null $invoice
 * @property-read PosSession|null $posSession
 * @property-read SalesOrderDelivery|null $delivery
 */
#[Fillable(['customer_id', 'warehouse_id', 'currency', 'exchange_rate', 'ordered_on', 'customer_reference', 'note'])]
class SalesOrder extends Model
{
    use BelongsToCompany, HasDocumentNumber, HasExchangeRate, RecordsActivity;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'customer_id' => null,
        'channel' => 'manual',
        'pos_session_id' => null,
        'status' => 'draft',
        'payment_status' => 'unpaid',
        'exchange_rate' => '1',
        'customer_reference' => null,
        'external_ref' => null,
        'idempotency_key' => null,
        'note' => null,
        'subtotal' => 0,
        'discount_total' => 0,
        'tax_total' => 0,
        'total' => 0,
        'base_total' => 0,
        'returned_total' => 0,
        'paid_total' => 0,
    ];

    public static function numberPrefix(): string
    {
        return 'SO-';
    }

    protected function casts(): array
    {
        return [
            'channel' => SalesChannel::class,
            'status' => SalesOrderStatus::class,
            'payment_status' => PaymentStatus::class,
            'exchange_rate' => 'decimal:10',
            'ordered_on' => 'date',
            'subtotal' => MoneyCast::class.':currency',
            'discount_total' => MoneyCast::class.':currency',
            'tax_total' => MoneyCast::class.':currency',
            'total' => MoneyCast::class.':currency',
            'base_total' => MoneyCast::class,
            'returned_total' => MoneyCast::class.':currency',
            'paid_total' => MoneyCast::class.':currency',
            'confirmed_at' => 'datetime',
            'fulfilled_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // The plan's monthly order cap holds however the order is made (panel, till, API).
        static::creating(function (): void {
            PlanLimits::ensureCanAdd(app(CurrentCompany::class)->require(), 'monthly_orders');
        });

        static::saving(function (SalesOrder $order): void {
            $order->normaliseCurrency();

            $original = SalesOrderStatus::tryFrom((string) $order->getRawOriginal('status')) ?? SalesOrderStatus::Draft;

            if ($order->exists && $original !== SalesOrderStatus::Draft && $order->isDirty(['customer_id', 'warehouse_id', 'currency', 'exchange_rate'])) {
                throw SalesException::because('not_draft');
            }

            if ($order->exists && $order->isDirty('currency')) {
                $order->computeTotals();
            } elseif ($order->isDirty(['currency', 'exchange_rate'])) {
                $order->base_total = $order->toBase($order->total);
            }

            if (! $order->isDraft() && $order->isDirty(['status', 'paid_total', 'returned_total'])) {
                $order->refreshPaymentStatus();
            }
        });
    }

    /**
     * Orders placed through the API: the only ones an API token can see.
     *
     * @param  Builder<SalesOrder>  $query
     */
    public function scopeFromApi(Builder $query): void
    {
        $query->where('channel', SalesChannel::Api);
    }

    /**
     * Orders of the company's own online shop.
     *
     * @param  Builder<SalesOrder>  $query
     */
    public function scopeFromShop(Builder $query): void
    {
        $query->where('channel', SalesChannel::Shop);
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * @return BelongsTo<Warehouse, $this>
     */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    /**
     * The till session a POS sale was rung up in.
     *
     * @return BelongsTo<PosSession, $this>
     */
    public function posSession(): BelongsTo
    {
        return $this->belongsTo(PosSession::class);
    }

    /**
     * @return HasMany<SalesOrderItem, $this>
     */
    public function items(): HasMany
    {
        // Lines loaded through the order get it as their `order` relation.
        return $this->hasMany(SalesOrderItem::class)->chaperone('order');
    }

    /**
     * @return HasMany<SalesPayment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(SalesPayment::class);
    }

    /**
     * @return HasMany<SalesReturn, $this>
     */
    public function returns(): HasMany
    {
        return $this->hasMany(SalesReturn::class);
    }

    /**
     * @return HasOne<Invoice, $this>
     */
    public function invoice(): HasOne
    {
        return $this->hasOne(Invoice::class)->chaperone('salesOrder');
    }

    /**
     * Online shop orders only.
     *
     * @return HasOne<SalesOrderDelivery, $this>
     */
    public function delivery(): HasOne
    {
        return $this->hasOne(SalesOrderDelivery::class)->chaperone('salesOrder');
    }

    /**
     * The delivery of an online order; any other has none, and isn't looked up.
     */
    public function shopDelivery(): ?SalesOrderDelivery
    {
        return $this->channel === SalesChannel::Shop ? $this->delivery : null;
    }

    public function customerName(): string
    {
        return $this->customer->name ?? $this->delivery->name ?? __('sales.walk_in');
    }

    /**
     * Visits to the payment page (online shop orders).
     *
     * @return HasMany<ShopPayment, $this>
     */
    public function shopPayments(): HasMany
    {
        return $this->hasMany(ShopPayment::class);
    }

    public function isDraft(): bool
    {
        return $this->status === SalesOrderStatus::Draft;
    }

    /**
     * What the customer owes in all: the total less credit for returns.
     */
    public function amountDue(): Money
    {
        return $this->total->minus($this->returned_total);
    }

    /**
     * Still to pay; negative when the customer is owed a refund.
     */
    public function balance(): Money
    {
        return $this->amountDue()->minus($this->paid_total);
    }

    /**
     * What can be paid back: an advance on an order not yet shipped (e.g.
     * before cancelling it); once shipped, only what was paid beyond what is due.
     */
    public function refundable(): Money
    {
        if (! $this->status->isFulfilled()) {
            return $this->paid_total;
        }

        $over = $this->balance()->negated();

        return $over->isPositive() ? $over : Money::zero($this->currency);
    }

    /**
     * Set the payment status from what was paid and what is due; a shipped
     * order is completed once it is settled. Done on saving, whenever the
     * status or the money changes.
     */
    private function refreshPaymentStatus(): void
    {
        $due = $this->amountDue();
        $paid = $this->paid_total;

        $this->payment_status = match (true) {
            $paid->isGreaterThan($due) => PaymentStatus::RefundDue,
            $paid->isEqualTo($due) => PaymentStatus::Paid,
            $paid->isZero() => PaymentStatus::Unpaid,
            default => PaymentStatus::Partial,
        };

        if ($this->status->isFulfilled()) {
            $this->status = $this->payment_status === PaymentStatus::Paid ? SalesOrderStatus::Completed : SalesOrderStatus::Fulfilled;
        }
    }

    /**
     * Work out subtotal, discount, tax and totals from the lines and save
     * them. Each line is rounded to the currency's minor unit before summing,
     * as printed on the invoice. Call once after changing a draft's lines.
     */
    public function recalculateTotals(): void
    {
        $this->computeTotals();
        $this->saveQuietly();
    }

    private function computeTotals(): void
    {
        $totals = self::sumLines($this->items()->get(), $this->currency);

        $this->subtotal = $totals['subtotal'];
        $this->discount_total = $totals['discount'];
        $this->tax_total = $totals['tax'];
        $this->total = $totals['total'];
        $this->base_total = $this->toBase($this->total);
    }

    /**
     * Subtotal, discount, tax and total of order lines (saved or not, e.g.
     * a till's cart), each line rounded to the currency's minor unit first.
     *
     * @param  iterable<SalesOrderItem>  $items
     * @return array{subtotal: Money, discount: Money, tax: Money, total: Money}
     */
    public static function sumLines(iterable $items, string $currency): array
    {
        $gross = BigDecimal::zero();
        $discount = BigDecimal::zero();
        $tax = BigDecimal::zero();

        foreach ($items as $item) {
            $gross = $gross->plus($item->gross($currency));
            $discount = $discount->plus($item->discount($currency));
            $tax = $tax->plus($item->tax($currency));
        }

        return [
            'subtotal' => Money::of($gross, $currency),
            'discount' => Money::of($discount, $currency),
            'tax' => Money::of($tax, $currency),
            'total' => Money::of($gross->minus($discount)->plus($tax), $currency),
        ];
    }
}

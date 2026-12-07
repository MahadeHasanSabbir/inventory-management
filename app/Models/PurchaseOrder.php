<?php

namespace App\Models;

use App\Actions\Purchasing\PurchasingException;
use App\Enums\PurchaseOrderStatus;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasDocumentNumber;
use App\Support\Money\CurrencyConverter;
use App\Support\Money\MoneyCast;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Brick\Money\Money;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * An order to a supplier, in the supplier's (or any) currency. Editable as a
 * draft; once ordered, its lines, currency and exchange rate are fixed and
 * goods are received against it.
 *
 * @property int $id
 * @property int $company_id
 * @property string $number
 * @property int $supplier_id
 * @property int $warehouse_id
 * @property PurchaseOrderStatus $status
 * @property string $currency
 * @property string $exchange_rate
 * @property Carbon $ordered_on
 * @property Carbon|null $expected_on
 * @property string|null $supplier_reference
 * @property string|null $note
 * @property Money $subtotal
 * @property Money $tax_total
 * @property Money $total
 * @property Money $base_total
 * @property Carbon|null $ordered_at
 * @property int|null $ordered_by
 * @property Carbon|null $closed_at
 * @property int|null $closed_by
 * @property int|null $created_by
 * @property-read Supplier $supplier
 * @property-read Warehouse $warehouse
 */
#[Fillable([
    'supplier_id', 'warehouse_id', 'currency', 'exchange_rate', 'ordered_on', 'expected_on',
    'supplier_reference', 'note',
])]
class PurchaseOrder extends Model
{
    use BelongsToCompany, HasDocumentNumber;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'draft',
        'exchange_rate' => '1',
        'expected_on' => null,
        'supplier_reference' => null,
        'note' => null,
        'subtotal' => 0,
        'tax_total' => 0,
        'total' => 0,
        'base_total' => 0,
    ];

    public static function numberPrefix(): string
    {
        return 'PO-';
    }

    protected function casts(): array
    {
        return [
            'status' => PurchaseOrderStatus::class,
            'exchange_rate' => 'decimal:10',
            'ordered_on' => 'date',
            'expected_on' => 'date',
            'subtotal' => MoneyCast::class.':currency',
            'tax_total' => MoneyCast::class.':currency',
            'total' => MoneyCast::class.':currency',
            'base_total' => MoneyCast::class,
            'ordered_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (PurchaseOrder $order): void {
            $order->currency = strtoupper($order->currency);

            if ($order->currency === MoneyCast::baseCurrencyOf($order)) {
                $order->exchange_rate = '1';
            }

            $original = PurchaseOrderStatus::tryFrom((string) $order->getRawOriginal('status')) ?? PurchaseOrderStatus::Draft;

            if ($order->exists && $original !== PurchaseOrderStatus::Draft && $order->isDirty(['supplier_id', 'currency', 'exchange_rate'])) {
                throw PurchasingException::because('not_draft');
            }

            if ($order->exists && $order->isDirty('currency')) {
                $order->computeTotals();
            } elseif ($order->isDirty(['currency', 'exchange_rate'])) {
                $order->setBaseTotal();
            }
        });
    }

    /**
     * @return BelongsTo<Supplier, $this>
     */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /**
     * @return BelongsTo<Warehouse, $this>
     */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    /**
     * @return HasMany<PurchaseOrderItem, $this>
     */
    public function items(): HasMany
    {
        // Lines loaded through the order get it as their `order` relation.
        return $this->hasMany(PurchaseOrderItem::class)->chaperone('order');
    }

    /**
     * @return HasMany<GoodsReceipt, $this>
     */
    public function receipts(): HasMany
    {
        return $this->hasMany(GoodsReceipt::class);
    }

    public function isDraft(): bool
    {
        return $this->status === PurchaseOrderStatus::Draft;
    }

    public function isForeignCurrency(): bool
    {
        return $this->currency !== MoneyCast::baseCurrencyOf($this);
    }

    /**
     * Work out subtotal, tax and totals from the lines and save them. Each
     * line is rounded to the currency's minor unit before summing, as printed
     * on the order. Call once after changing a draft's lines (the order forms
     * do; placing an order does too).
     */
    public function recalculateTotals(): void
    {
        $this->computeTotals();
        $this->saveQuietly();
    }

    private function computeTotals(): void
    {
        $subtotal = BigDecimal::zero();
        $tax = BigDecimal::zero();

        foreach ($this->items()->get() as $item) {
            $subtotal = $subtotal->plus($item->subtotal($this->currency));
            $tax = $tax->plus($item->tax($this->currency));
        }

        $this->subtotal = Money::of($subtotal, $this->currency);
        $this->tax_total = Money::of($tax, $this->currency);
        $this->total = Money::of($subtotal->plus($tax), $this->currency);
        $this->setBaseTotal();
    }

    /**
     * A unit cost in the order's currency, as base-currency cost for stock.
     */
    public function toBaseCost(string|BigDecimal $unitCost): BigDecimal
    {
        return BigDecimal::of((string) $unitCost)
            ->multipliedBy($this->exchange_rate)
            ->toScale(6, RoundingMode::HalfUp);
    }

    private function setBaseTotal(): void
    {
        $this->base_total = app(CurrencyConverter::class)->toBase($this->total, rate: BigDecimal::of($this->exchange_rate));
    }
}

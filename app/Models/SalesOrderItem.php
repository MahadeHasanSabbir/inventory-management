<?php

namespace App\Models;

use App\Actions\Sales\SalesException;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\RecordsActivity;
use App\Support\Inventory\Quantity;
use App\Support\Money\MoneyFormatter;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Brick\Money\Money;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One item on a sales order. Lines change only while the order is a draft;
 * after that only the cost (taken when it ships) and the returned quantity
 * move. Order totals are worked out by SalesOrder::recalculateTotals().
 *
 * Amounts, each rounded to the currency's minor unit:
 *   gross = quantity × unit price · discount = gross × discount rate
 *   net = gross − discount · tax = net × tax rate
 *
 * @property int $id
 * @property int $company_id
 * @property int $sales_order_id
 * @property int $product_variant_id
 * @property int|null $batch_id
 * @property string $quantity
 * @property string $returned_quantity
 * @property string $unit_price
 * @property string $discount_rate
 * @property string $tax_rate
 * @property string|null $unit_cost
 * @property-read SalesOrder $order
 * @property-read ProductVariant $variant
 * @property-read Batch|null $batch
 */
#[Fillable(['product_variant_id', 'batch_id', 'quantity', 'unit_price', 'discount_rate', 'tax_rate'])]
class SalesOrderItem extends Model
{
    use BelongsToCompany, RecordsActivity;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'batch_id' => null,
        'returned_quantity' => '0',
        'discount_rate' => '0',
        'tax_rate' => '0',
        'unit_cost' => null,
    ];

    /**
     * Cost snapshot and returns are set by fulfilment and returns, which the ledger records.
     *
     * @return list<string>
     */
    protected function activityIgnoredChanges(): array
    {
        return ['unit_cost', 'returned_quantity'];
    }

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:3',
            'returned_quantity' => 'decimal:3',
            'unit_price' => 'decimal:6',
            'discount_rate' => 'decimal:4',
            'tax_rate' => 'decimal:4',
            'unit_cost' => 'decimal:6',
        ];
    }

    /**
     * An unsaved line at the catalog price and the product's tax rate, as the
     * till sells it (and shows it in the cart).
     */
    public static function fromCatalog(ProductVariant $variant, BigDecimal $quantity, BigDecimal $discountRate): self
    {
        return new self([
            'product_variant_id' => $variant->id,
            'quantity' => (string) $quantity,
            'unit_price' => (string) $variant->price->getAmount(),
            'discount_rate' => (string) $discountRate,
            'tax_rate' => $variant->product->taxRate->rate ?? '0',
        ]);
    }

    protected static function booted(): void
    {
        // Lines loaded through the order have it set (chaperone); others load it once here.
        static::saving(function (SalesOrderItem $item): void {
            if (! $item->loadMissing('order')->order->isDraft() && $item->isDirty(['product_variant_id', 'batch_id', 'quantity', 'unit_price', 'discount_rate', 'tax_rate'])) {
                throw SalesException::because('not_draft');
            }
        });

        static::deleting(function (SalesOrderItem $item): void {
            if (! $item->loadMissing('order')->order->isDraft()) {
                throw SalesException::because('not_draft');
            }
        });
    }

    /**
     * @return BelongsTo<SalesOrder, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(SalesOrder::class, 'sales_order_id');
    }

    /**
     * @return BelongsTo<ProductVariant, $this>
     */
    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id')->withTrashed();
    }

    /**
     * @return BelongsTo<Batch, $this>
     */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(Batch::class);
    }

    /**
     * @return HasMany<SalesOrderItemAllocation, $this>
     */
    public function allocations(): HasMany
    {
        return $this->hasMany(SalesOrderItemAllocation::class);
    }

    /**
     * Quantity × unit price.
     */
    public function gross(string $currency): BigDecimal
    {
        return BigDecimal::of($this->quantity)
            ->multipliedBy($this->unit_price)
            ->toScale(MoneyFormatter::scale($currency), RoundingMode::HalfUp);
    }

    public function discount(string $currency): BigDecimal
    {
        return self::percent($this->gross($currency), $this->discount_rate, $currency);
    }

    /**
     * After discount, before tax.
     */
    public function net(string $currency): BigDecimal
    {
        return $this->gross($currency)->minus($this->discount($currency));
    }

    public function tax(string $currency): BigDecimal
    {
        return self::percent($this->net($currency), $this->tax_rate, $currency);
    }

    /**
     * The line amount after discount, before tax, in the order's currency.
     */
    public function lineTotal(): Money
    {
        $currency = $this->order->currency;

        return Money::of($this->net($currency), $currency);
    }

    /**
     * What returning part of the line credits the customer: its share of the
     * line's amount with tax.
     */
    public function creditFor(BigDecimal $quantity): BigDecimal
    {
        $currency = $this->order->currency;

        return $this->net($currency)
            ->plus($this->tax($currency))
            ->multipliedBy($quantity)
            ->dividedBy($this->quantity, MoneyFormatter::scale($currency), RoundingMode::HalfUp);
    }

    /**
     * The shipped parts (lots, serial units) that have not all come back.
     *
     * @return Collection<int, SalesOrderItemAllocation>
     */
    public function openAllocations(): Collection
    {
        return $this->allocations->filter(fn (SalesOrderItemAllocation $allocation): bool => $allocation->returnable()->isPositive());
    }

    /**
     * What the customer pays for the line, as the online shop shows it.
     */
    public function totalWithTax(string $currency): Money
    {
        return Money::of($this->net($currency)->plus($this->tax($currency)), $currency);
    }

    /**
     * Shipped and not yet returned.
     */
    public function returnable(): BigDecimal
    {
        return BigDecimal::max(BigDecimal::of($this->quantity)->minus($this->returned_quantity), BigDecimal::zero())
            ->toScale(Quantity::SCALE);
    }

    private static function percent(BigDecimal $amount, string $rate, string $currency): BigDecimal
    {
        return $amount->multipliedBy($rate)->dividedBy(100, MoneyFormatter::scale($currency), RoundingMode::HalfUp);
    }
}

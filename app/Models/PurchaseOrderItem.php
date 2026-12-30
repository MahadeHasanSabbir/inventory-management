<?php

namespace App\Models;

use App\Actions\Purchasing\PurchasingException;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\RecordsActivity;
use App\Support\Inventory\Quantity;
use App\Support\Money\MoneyFormatter;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Brick\Money\Money;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One item on a purchase order. Lines change only while the order is a
 * draft; after that only the received quantity moves (by receiving).
 * Order totals are worked out by PurchaseOrder::recalculateTotals().
 *
 * @property int $id
 * @property int $company_id
 * @property int $purchase_order_id
 * @property int $product_variant_id
 * @property string $quantity
 * @property string $received_quantity
 * @property string $unit_cost
 * @property string $tax_rate
 * @property-read PurchaseOrder $order
 * @property-read ProductVariant $variant
 */
#[Fillable(['product_variant_id', 'quantity', 'unit_cost', 'tax_rate'])]
class PurchaseOrderItem extends Model
{
    use BelongsToCompany, RecordsActivity;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'received_quantity' => '0',
        'tax_rate' => '0',
    ];

    /**
     * Set by receiving, which goods receipts record.
     *
     * @return list<string>
     */
    protected function activityIgnoredChanges(): array
    {
        return ['received_quantity'];
    }

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:3',
            'received_quantity' => 'decimal:3',
            'unit_cost' => 'decimal:6',
            'tax_rate' => 'decimal:4',
        ];
    }

    protected static function booted(): void
    {
        // Lines loaded through the order have it set (chaperone); others load it once here.
        static::saving(function (PurchaseOrderItem $item): void {
            if (! $item->loadMissing('order')->order->isDraft() && $item->isDirty(['product_variant_id', 'quantity', 'unit_cost', 'tax_rate'])) {
                throw PurchasingException::because('not_draft');
            }
        });

        static::deleting(function (PurchaseOrderItem $item): void {
            if (! $item->loadMissing('order')->order->isDraft()) {
                throw PurchasingException::because('not_draft');
            }
        });
    }

    /**
     * @return BelongsTo<PurchaseOrder, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class, 'purchase_order_id');
    }

    /**
     * @return BelongsTo<ProductVariant, $this>
     */
    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id')->withTrashed();
    }

    /**
     * Quantity × unit cost, rounded to the currency's minor unit.
     */
    public function subtotal(string $currency): BigDecimal
    {
        return BigDecimal::of($this->quantity)
            ->multipliedBy($this->unit_cost)
            ->toScale(MoneyFormatter::scale($currency), RoundingMode::HalfUp);
    }

    public function tax(string $currency): BigDecimal
    {
        return $this->subtotal($currency)
            ->multipliedBy($this->tax_rate)
            ->dividedBy(100, MoneyFormatter::scale($currency), RoundingMode::HalfUp);
    }

    /**
     * The line amount before tax, in the order's currency.
     */
    public function lineTotal(): Money
    {
        $currency = $this->order->currency;

        return Money::of($this->subtotal($currency), $currency);
    }

    /**
     * Still to come: ordered minus received, never below zero.
     */
    public function outstanding(): BigDecimal
    {
        return BigDecimal::max(BigDecimal::of($this->quantity)->minus($this->received_quantity), BigDecimal::zero())
            ->toScale(Quantity::SCALE);
    }
}

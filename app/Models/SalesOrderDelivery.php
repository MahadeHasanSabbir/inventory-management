<?php

namespace App\Models;

use App\Enums\DeliveryStatus;
use App\Enums\SalesOrderStatus;
use App\Enums\ShopPaymentMethod;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\RecordsActivity;
use App\Models\Concerns\Translatable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * The online shop's side of a sales order: who it goes to, how it is paid and
 * where the parcel is. The customer's details are only for the company's
 * staff; the shop API never gives them back.
 *
 * @property int $id
 * @property int $company_id
 * @property int $sales_order_id
 * @property string $name
 * @property string $phone as BdPhone writes it
 * @property string|null $email
 * @property string $address
 * @property string $area
 * @property string $city
 * @property string $zone the delivery area's name when it was ordered
 * @property int|null $sales_order_item_id the line with the delivery charge
 * @property string|null $coupon
 * @property string $source web, or agent (an AI agent prepared the cart)
 * @property ShopPaymentMethod $payment_method
 * @property Carbon|null $payment_expires_at
 * @property DeliveryStatus $status
 * @property string|null $courier
 * @property string|null $tracking_code
 * @property string|null $tracking_url
 * @property Carbon|null $packed_at
 * @property Carbon|null $shipped_at
 * @property Carbon|null $delivered_at
 * @property Carbon|null $returned_at
 * @property Carbon|null $changed_at when the status or tracking last changed
 * @property Carbon|null $created_at
 * @property-read SalesOrder $salesOrder
 */
#[Fillable([
    'name', 'phone', 'email', 'address', 'area', 'city', 'zone', 'sales_order_item_id', 'coupon', 'source',
    'payment_method', 'payment_expires_at', 'courier', 'tracking_code', 'tracking_url',
])]
class SalesOrderDelivery extends Model
{
    use BelongsToCompany, RecordsActivity, Translatable;

    /**
     * What the customer sees of the parcel.
     */
    public const array TRACKED = ['status', 'courier', 'tracking_code', 'tracking_url'];

    /**
     * @var list<string>
     */
    public array $translatable = ['zone'];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'email' => null,
        'sales_order_item_id' => null,
        'coupon' => null,
        'payment_expires_at' => null,
        'status' => 'pending',
        'courier' => null,
        'tracking_code' => null,
        'tracking_url' => null,
        'packed_at' => null,
        'shipped_at' => null,
        'delivered_at' => null,
        'returned_at' => null,
        'changed_at' => null,
    ];

    protected function casts(): array
    {
        return [
            'payment_method' => ShopPaymentMethod::class,
            'payment_expires_at' => 'datetime',
            'status' => DeliveryStatus::class,
            'packed_at' => 'datetime',
            'shipped_at' => 'datetime',
            'delivered_at' => 'datetime',
            'returned_at' => 'datetime',
            'changed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (SalesOrderDelivery $delivery): void {
            if ($delivery->isDirty(self::TRACKED)) {
                $delivery->changed_at = now();
            }
        });
    }

    /**
     * @return BelongsTo<SalesOrder, $this>
     */
    public function salesOrder(): BelongsTo
    {
        return $this->belongsTo(SalesOrder::class);
    }

    /**
     * Those that awaitsPayment(), or the others. Static like ProductVariant::whereMatching().
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public static function whereAwaitingPayment(Builder $query, bool $awaiting = true): Builder
    {
        return $query->whereNull('payment_expires_at', not: $awaiting);
    }

    /**
     * Placed, but not to be packed yet: the customer still has to pay online.
     */
    public function awaitsPayment(): bool
    {
        return $this->payment_expires_at !== null;
    }

    /**
     * Until when staff can pack a cash order before it is cancelled (see
     * CancelUnpackedShopOrder), or null when it isn't waiting for that. A
     * change of the delivery starts the days again.
     *
     * @param  int|null  $days  the shop's; null: never cancelled
     */
    public function unpackedUntil(?int $days): ?Carbon
    {
        $waits = $this->payment_method === ShopPaymentMethod::CashOnDelivery
            && $this->status === DeliveryStatus::Pending
            && $this->salesOrder->status === SalesOrderStatus::Confirmed
            && $this->salesOrder->paid_total->isZero();

        return $waits && $days !== null ? ($this->changed_at ?? $this->created_at)?->copy()->addDays($days) : null;
    }

    /**
     * Statuses staff can choose now. Shipping and returning have their own
     * actions, because they move stock.
     *
     * @return list<DeliveryStatus>
     */
    public function choices(): array
    {
        return match (true) {
            $this->awaitsPayment(), $this->status === DeliveryStatus::Returned => [],
            $this->salesOrder->status === SalesOrderStatus::Confirmed => [DeliveryStatus::Pending, DeliveryStatus::Packed],
            $this->salesOrder->status->isFulfilled() => [DeliveryStatus::Shipped, DeliveryStatus::Delivered],
            default => [],
        };
    }

    /**
     * Set the status and when it was reached. Going back a step (a mistake)
     * forgets the times of the steps after it.
     */
    public function moveTo(DeliveryStatus $status): void
    {
        $this->status = $status;
        $after = $status === DeliveryStatus::Pending;

        foreach ([DeliveryStatus::Packed, DeliveryStatus::Shipped, DeliveryStatus::Delivered, DeliveryStatus::Returned] as $step) {
            $column = $step->value.'_at';

            if ($after) {
                $this->setAttribute($column, null);
            } elseif ($step === $status) {
                $this->setAttribute($column, $this->getAttribute($column) ?? now());
                $after = true;
            }
        }
    }

    public function fullAddress(): string
    {
        return "{$this->address}, {$this->area}, {$this->city}";
    }
}

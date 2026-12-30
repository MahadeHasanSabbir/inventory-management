<?php

namespace App\Http\Api\Shop;

use App\Enums\DeliveryStatus;
use App\Enums\PaymentKind;
use App\Enums\PaymentStatus;
use App\Enums\SalesOrderStatus;
use App\Enums\ShopPaymentStatus;
use App\Http\Api\MoneyData;
use App\Models\SalesOrder;
use App\Models\SalesOrderDelivery;
use App\Models\SalesOrderItem;
use App\Models\SalesPayment;
use App\Support\Images\ResponsiveImages;
use App\Support\Shop\ShopPrice;
use Brick\Math\RoundingMode;
use Brick\Money\Money;
use Carbon\CarbonInterface;
use LogicException;

/**
 * An online order as the shop API writes it (docs/shop-api). Never with the
 * customer's name, phone or address: an order id is easy to guess.
 */
final class OrderData
{
    public function __construct(private readonly ResponsiveImages $images) {}

    /**
     * @return array<string, mixed>
     */
    public function of(SalesOrder $order): array
    {
        $order->loadMissing(['delivery', 'items.variant.product', 'payments', 'shopPayments']);
        $delivery = $order->delivery ?? throw new LogicException("Order {$order->number} is not from the online shop.");

        [$charge, $goods] = $order->items->partition(fn (SalesOrderItem $item): bool => $item->id === $delivery->sales_order_item_id);
        $this->images->load($goods->map(fn (SalesOrderItem $item): ?string => $item->variant->product->images()[0] ?? null));

        $total = fn (iterable $items): Money => SalesOrder::sumLines($items, $order->currency)['total'];
        $subtotal = $total($goods->map(self::withoutCoupon(...)));

        return [
            'id' => $order->id,
            'number' => $order->number,
            'placed_at' => $order->created_at?->toIso8601String(),
            'status' => self::status($order, $delivery),
            'payment' => [
                'method' => $delivery->payment_method->value,
                'status' => self::paymentStatus($order, $delivery),
                'expires_at' => $delivery->payment_expires_at?->toIso8601String(),
            ],
            'delivery' => self::delivery($delivery),
            'timeline' => self::timeline($order, $delivery),
            'lines' => $goods->map($this->line(...))->values()->all(),
            'subtotal' => MoneyData::of($subtotal),
            'discount' => MoneyData::of($subtotal->minus($total($goods))),
            'delivery_charge' => MoneyData::of($total($charge)),
            'total' => MoneyData::of($order->total),
            'coupon' => $delivery->coupon,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function delivery(SalesOrderDelivery $delivery): array
    {
        return [
            'status' => $delivery->status->value,
            'zone' => $delivery->zone,
            'courier' => $delivery->courier,
            'tracking_code' => $delivery->tracking_code,
            'tracking_url' => $delivery->tracking_url,
            'updated_at' => $delivery->changed_at?->toIso8601String(),
        ];
    }

    private static function status(SalesOrder $order, SalesOrderDelivery $delivery): string
    {
        return match (true) {
            $order->status === SalesOrderStatus::Cancelled => 'cancelled',
            $delivery->awaitsPayment() => 'awaiting_payment',
            $delivery->status === DeliveryStatus::Returned => 'returned',
            $delivery->status === DeliveryStatus::Delivered => 'delivered',
            default => 'processing',
        };
    }

    private static function paymentStatus(SalesOrder $order, SalesOrderDelivery $delivery): string
    {
        $late = $order->shopPayments->pluck('status');

        return match (true) {
            $order->payment_status === PaymentStatus::RefundDue, $late->contains(ShopPaymentStatus::RefundDue) => 'refund_due',
            $order->paid_total->isPositive() => $order->payment_status === PaymentStatus::Paid ? 'paid' : 'unpaid',
            $order->payments->contains('kind', PaymentKind::Refund), $late->contains(ShopPaymentStatus::Refunded) => 'refunded',
            $delivery->awaitsPayment() => 'pending',
            // Nothing to pay.
            $order->total->isZero() => 'paid',
            default => 'unpaid',
        };
    }

    /**
     * @return list<array{event: string, at: string}>
     */
    private static function timeline(SalesOrder $order, SalesOrderDelivery $delivery): array
    {
        $paid = $order->payments->where('kind', PaymentKind::Payment)->sortBy('id');
        $covered = $paid->reduce(fn (Money $sum, SalesPayment $payment): Money => $sum->plus($payment->amount), Money::zero($order->currency));

        return collect([
            'placed' => $order->created_at,
            'paid' => $paid->isNotEmpty() && $covered->isGreaterThanOrEqualTo($order->total) ? $paid->last()->created_at : null,
            'packed' => $delivery->packed_at,
            'shipped' => $delivery->shipped_at,
            'delivered' => $delivery->delivered_at,
            'returned' => $delivery->returned_at,
            'cancelled' => $order->cancelled_at,
        ])
            ->filter()
            // Stable, so events of the same second keep this order.
            ->sortBy(fn (CarbonInterface $at): int => $at->getTimestamp())
            ->map(fn (CarbonInterface $at, string $event): array => ['event' => $event, 'at' => $at->toIso8601String()])
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function line(SalesOrderItem $item): array
    {
        $product = $item->variant->product;
        $currency = $item->order->currency;

        return [
            'name' => $item->variant->displayName(),
            'image' => $this->images->data($product->images()[0] ?? null, $product->name),
            'product_slug' => $product->slug,
            'quantity' => $item->quantity,
            'unit_price' => MoneyData::of(ShopPrice::withTax(Money::of($item->unit_price, $currency, roundingMode: RoundingMode::HalfUp), $item->tax_rate)),
            'line_total' => MoneyData::of(self::withoutCoupon($item)->totalWithTax($currency)),
        ];
    }

    private static function withoutCoupon(SalesOrderItem $item): SalesOrderItem
    {
        return $item->replicate()->fill(['discount_rate' => '0']);
    }
}

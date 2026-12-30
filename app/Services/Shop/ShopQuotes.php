<?php

namespace App\Services\Shop;

use App\Enums\ShopCouponType;
use App\Models\DeliveryZone;
use App\Models\ProductVariant;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Support\Money\CurrencyConverter;
use App\Support\Shop\ShopPrice;
use Brick\Math\BigDecimal;
use Brick\Money\Money;

/**
 * Prices a cart of the online shop. The lines are worked out as sales order
 * lines, so an order made from a quote has exactly its total. Reserves nothing.
 */
final class ShopQuotes
{
    /** The most of one item a single order can take. */
    public const int MAX_QUANTITY = 100;

    public function __construct(
        public readonly ShopCatalog $catalog,
        private readonly ShopCoupons $coupons,
        private readonly CurrencyConverter $converter,
    ) {}

    /**
     * @param  list<array{variant_id: int|string, quantity: int|float|string}>  $items  a variant once
     * @param  string|null  $phone  as BdPhone writes it
     * @param  bool  $lockCoupon  see ShopCoupons::apply()
     *
     * @throws ShopException when the shop doesn't deliver to the zone
     */
    public function make(array $items, ?int $zoneId = null, ?string $couponCode = null, ?string $phone = null, bool $lockCoupon = false): Quote
    {
        $zone = $zoneId === null
            ? null
            : DeliveryZone::query()->served()->find($zoneId) ?? throw ShopException::because('zone_unavailable');

        $currency = $this->converter->baseCurrency();
        $lines = $this->lines($items, $currency);
        // Those that can be ordered.
        $items = array_filter(array_column($lines, 'item'));
        $subtotal = SalesOrder::sumLines($items, $currency)['total'];
        $coupon = $couponProblem = null;

        if (filled($couponCode)) {
            try {
                $coupon = $this->coupons->apply($couponCode, $subtotal, $phone, $lockCoupon);
            } catch (ShopException $e) {
                $couponProblem = $e;
            }
        }

        if ($coupon?->type === ShopCouponType::Percent) {
            foreach ($items as $item) {
                $item->fill(['discount_rate' => $coupon->percent]);
            }
        }

        ['total' => $goods, 'tax' => $tax] = SalesOrder::sumLines($items, $currency);
        $delivery = match (true) {
            $zone === null => null,
            $coupon?->type === ShopCouponType::FreeDelivery => Money::zero($currency),
            default => $zone->chargeFor($goods),
        };

        return new Quote(
            lines: $lines,
            subtotal: $subtotal,
            discount: $subtotal->minus($goods),
            delivery: $delivery,
            taxIncluded: $tax,
            total: $goods->plus($delivery ?? Money::zero($currency)),
            zone: $zone,
            couponCode: $coupon->code ?? (filled($couponCode) ? trim($couponCode) : null),
            coupon: $coupon,
            couponProblem: $couponProblem,
        );
    }

    /**
     * @param  list<array{variant_id: int|string, quantity: int|float|string}>  $items
     * @return list<QuoteLine>
     */
    private function lines(array $items, string $currency): array
    {
        $variants = ProductVariant::query()
            // Items the shop never showed are unknown to its customers.
            ->whereHas('product', fn ($products) => $products->where('is_online', true))
            ->with(['product.taxRate', 'product.unit'])
            ->findMany(array_column($items, 'variant_id'))
            ->keyBy('id');
        $stock = $this->catalog->stockOf($variants->modelKeys());

        return array_map(function (array $item) use ($variants, $stock, $currency): QuoteLine {
            $quantity = BigDecimal::of((string) $item['quantity']);
            $variant = $variants->get((int) $item['variant_id']);

            if ($variant === null) {
                return new QuoteLine((int) $item['variant_id'], $quantity, problem: 'not_found');
            }

            $available = $variant->product->track_stock ? $stock[$variant->id] : null;
            $problem = match (true) {
                ! $variant->isSellable() => 'not_sellable',
                ! $variant->allowsFractions() && ! $quantity->getFractionalPart()->isZero() => 'quantity_step',
                $available !== null && $quantity->isGreaterThan($available) => 'insufficient',
                default => null,
            };
            $line = SalesOrderItem::fromCatalog($variant, $quantity, BigDecimal::zero());

            return new QuoteLine(
                variantId: $variant->id,
                quantity: $quantity,
                variant: $variant,
                problem: $problem,
                available: $available,
                item: $problem === null ? $line : null,
                unitPrice: ShopPrice::withTax($variant->price, $variant->product->taxRate?->rate),
                total: $line->totalWithTax($currency),
            );
        }, $items);
    }
}

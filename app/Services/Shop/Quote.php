<?php

namespace App\Services\Shop;

use App\Models\DeliveryZone;
use App\Models\ShopCoupon;
use Brick\Money\Money;

/**
 * A priced cart. All amounts include tax and are in the base currency:
 * total = subtotal − discount + delivery. Lines with a problem count for nothing.
 */
final readonly class Quote
{
    /**
     * @param  list<QuoteLine>  $lines
     */
    public function __construct(
        public array $lines,
        public Money $subtotal,
        public Money $discount,
        /** Null until the area is known. */
        public ?Money $delivery,
        public Money $taxIncluded,
        public Money $total,
        public ?DeliveryZone $zone = null,
        public ?string $couponCode = null,
        public ?ShopCoupon $coupon = null,
        public ?ShopException $couponProblem = null,
    ) {}

    /**
     * Whether it can be ordered as it is.
     */
    public function ok(): bool
    {
        return $this->couponProblem === null
            && array_all($this->lines, fn (QuoteLine $line): bool => $line->problem === null);
    }
}

<?php

namespace App\Services\Shop;

use App\Models\ProductVariant;
use App\Models\SalesOrderItem;
use Brick\Math\BigDecimal;
use Brick\Money\Money;

/**
 * One item of a priced cart.
 */
final readonly class QuoteLine
{
    public function __construct(
        public int $variantId,
        public BigDecimal $quantity,
        /** Null when the shop has no such item. */
        public ?ProductVariant $variant = null,
        /** Why it can't be ordered: not_found, not_sellable, insufficient or quantity_step. */
        public ?string $problem = null,
        /** Null: not tracked. */
        public ?BigDecimal $available = null,
        /** As it goes on the order, coupon included. Null when it can't be ordered. */
        public ?SalesOrderItem $item = null,
        public ?Money $unitPrice = null,
        /** Before the coupon, with tax. */
        public ?Money $total = null,
    ) {}
}

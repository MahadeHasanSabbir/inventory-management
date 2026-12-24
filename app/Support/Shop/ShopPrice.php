<?php

namespace App\Support\Shop;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Brick\Money\Money;

/**
 * Shop prices include tax; the catalog's don't. Rounded as a sales order line of one unit is.
 */
final class ShopPrice
{
    public static function withTax(Money $net, ?string $rate): Money
    {
        return $rate === null ? $net : $net->plus($net->multipliedBy(BigDecimal::of($rate)->withPointMovedLeft(2), RoundingMode::HalfUp));
    }

    /**
     * The same in SQL: minor units with tax, inside a query on variants of an outer "products".
     */
    public static function sql(string $column): string
    {
        return "({$column} + ROUND({$column} * COALESCE((SELECT tax_rates.rate FROM tax_rates WHERE tax_rates.id = products.tax_rate_id), 0) / 100))";
    }
}

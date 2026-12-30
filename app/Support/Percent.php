<?php

namespace App\Support;

use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;

/**
 * Percentages typed in a form (discounts): 0 to 100, up to 4 decimals, as stored.
 */
final class Percent
{
    public const int SCALE = 4;

    /**
     * Null for junk, values outside 0–100 and more decimals than are stored; blank is 0.
     */
    public static function parse(string|int|BigDecimal|null $value): ?BigDecimal
    {
        try {
            $rate = BigDecimal::of(blank($value) ? '0' : trim((string) $value));
        } catch (MathException) {
            return null;
        }

        if ($rate->isNegative() || $rate->isGreaterThan(100) || $rate->getScale() > self::SCALE) {
            return null;
        }

        return $rate;
    }
}

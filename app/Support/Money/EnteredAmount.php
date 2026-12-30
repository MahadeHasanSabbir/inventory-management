<?php

namespace App\Support\Money;

use Brick\Math\Exception\MathException;
use Brick\Money\Money;

/**
 * An amount typed in a form ("12.50") as Money in the given currency.
 */
final class EnteredAmount
{
    /**
     * Null for junk, negatives, more decimals than the currency allows, and
     * (unless allowed) zero; callers report it in their own words.
     */
    public static function parse(Money|string|int|null $value, string $currency, bool $allowZero = false): ?Money
    {
        if ($value instanceof Money) {
            $amount = $value;
        } else {
            try {
                $amount = Money::of(trim((string) ($value ?? '')), $currency);
            } catch (MathException) {
                return null;
            }
        }

        if ($amount->getCurrency()->getCurrencyCode() !== $currency || $amount->isNegative() || ($amount->isZero() && ! $allowZero)) {
            return null;
        }

        return $amount;
    }
}

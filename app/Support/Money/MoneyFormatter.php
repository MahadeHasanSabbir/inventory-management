<?php

namespace App\Support\Money;

use Brick\Money\Currency;
use Brick\Money\Money;

/**
 * Locale-aware display of money. Western digits for every locale for now;
 * an opt-in for Bangla digits comes with the translation pass.
 */
final class MoneyFormatter
{
    public static function format(?Money $money, ?string $locale = null): string
    {
        if ($money === null) {
            return '—';
        }

        return $money->formatToLocale(self::intlLocale($locale ?? app()->getLocale()));
    }

    public static function intlLocale(string $locale): string
    {
        return match ($locale) {
            'bn' => 'bn_BD@numbers=latn',
            'en' => 'en_US',
            default => $locale,
        };
    }

    /**
     * Decimal places of a currency, e.g. 2 for USD, 0 for JPY.
     */
    public static function scale(string $currency): int
    {
        return Currency::of($currency)->getDefaultFractionDigits();
    }
}

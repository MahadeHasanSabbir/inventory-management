<?php

namespace App\Support\Money;

use App\Support\Decimal;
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

    /**
     * A unit price or cost stored with up to 6 decimals: shown like money when
     * it fits the currency's minor unit, otherwise with all its decimals
     * ("USD 0.0125").
     */
    public static function unitAmount(string $amount, string $currency, ?string $locale = null): string
    {
        $trimmed = Decimal::trim($amount);
        $decimals = str_contains($trimmed, '.') ? strlen($trimmed) - strpos($trimmed, '.') - 1 : 0;

        return $decimals <= self::scale($currency)
            ? self::format(Money::of($trimmed, $currency), $locale)
            : $currency.' '.$trimmed;
    }

    /**
     * "1 USD = 122.5 BDT": an exchange rate into the base currency.
     */
    public static function rateLabel(string $currency, string $rate, string $base): string
    {
        return '1 '.$currency.' = '.Decimal::trim($rate).' '.$base;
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

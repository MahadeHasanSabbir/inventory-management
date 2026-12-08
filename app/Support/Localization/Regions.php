<?php

namespace App\Support\Localization;

use Brick\Money\Currency;
use Brick\Money\IsoCurrencyProvider;
use DateTimeZone;
use Locale;

/**
 * Country, currency and timezone options, localised with intl.
 * Country and currency lists come from brick/money's ISO 3166/4217 data.
 */
final class Regions
{
    /**
     * @return array<string, string> ISO 3166 alpha-2 => localised name
     */
    public static function countries(?string $locale = null): array
    {
        $locale ??= app()->getLocale();

        /** @var array<string, list<string>> $map */
        $map = require base_path('vendor/brick/money/data/country-to-currency.php');

        $countries = [];

        foreach (array_keys($map) as $code) {
            $countries[$code] = Locale::getDisplayRegion('-'.$code, $locale) ?: $code;
        }

        asort($countries, SORT_LOCALE_STRING);

        return $countries;
    }

    /**
     * @return array<string, string> ISO 4217 code => "CODE — name"
     */
    public static function currencies(): array
    {
        // Built once per request: currency fields call this on every form update.
        return once(function (): array {
            $currencies = [];

            foreach (IsoCurrencyProvider::getInstance()->getAvailableCurrencies() as $currency) {
                $currencies[$currency->getCurrencyCode()] = $currency->getCurrencyCode().' — '.$currency->getName();
            }

            ksort($currencies);

            return $currencies;
        });
    }

    public static function currencyForCountry(?string $country): ?string
    {
        if ($country === null) {
            return null;
        }

        try {
            return IsoCurrencyProvider::getInstance()->getCurrencyForCountry($country)->getCurrencyCode();
        } catch (\Throwable) {
            // No single official currency (or unknown country): let the user pick.
            return null;
        }
    }

    public static function isCurrency(string $code): bool
    {
        try {
            Currency::of($code);

            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * @return array<string, string>
     */
    public static function timezones(): array
    {
        $zones = DateTimeZone::listIdentifiers();

        return array_combine($zones, $zones);
    }

    /**
     * A sensible default timezone for a country, when it has exactly one.
     */
    public static function timezoneForCountry(?string $country): ?string
    {
        if ($country === null) {
            return null;
        }

        $zones = DateTimeZone::listIdentifiers(DateTimeZone::PER_COUNTRY, $country);

        return count($zones) === 1 ? $zones[0] : null;
    }
}

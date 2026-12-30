<?php

namespace App\Support\Money;

use App\Models\ExchangeRate;
use App\Support\Tenancy\CurrentCompany;
use Brick\Math\BigDecimal;
use Brick\Math\BigNumber;
use Brick\Math\BigRational;
use Brick\Math\RoundingMode;
use Brick\Money\Context\DefaultContext;
use Brick\Money\Money;
use Carbon\CarbonInterface;

/**
 * Converts between the current company's base currency and the others it uses.
 *
 * Rates are "base units per 1 foreign unit", effective from their date until a
 * newer one. Results are rounded half-up to the target currency's minor unit.
 */
final class CurrencyConverter
{
    public function __construct(private readonly CurrentCompany $current) {}

    public function baseCurrency(): string
    {
        return $this->current->require()->base_currency;
    }

    /**
     * Base units per 1 unit of the currency, on the date (default: today in the company's timezone).
     *
     * @throws MissingExchangeRate
     */
    public function rate(string $currency, ?CarbonInterface $on = null): BigDecimal
    {
        if ($currency === $this->baseCurrency()) {
            return BigDecimal::one();
        }

        $date = $this->date($on);

        $rate = ExchangeRate::query()
            ->where('currency', $currency)
            ->whereDate('effective_on', '<=', $date)
            ->orderByDesc('effective_on')
            ->value('rate');

        return $rate === null
            ? throw MissingExchangeRate::for($currency, $date)
            : BigDecimal::of($rate);
    }

    /**
     * @param  BigNumber|string|null  $rate  a fixed rate (e.g. the one stored on a document); looked up when null
     */
    public function toBase(Money $money, ?CarbonInterface $on = null, BigNumber|string|null $rate = null): Money
    {
        $currency = $money->getCurrency()->getCurrencyCode();
        $rate ??= $this->rate($currency, $on);

        return $money->convertedTo($this->baseCurrency(), $rate, new DefaultContext, RoundingMode::HalfUp);
    }

    /**
     * @param  BigNumber|string|null  $rate  a fixed rate (base units per unit of $currency); looked up when null
     */
    public function fromBase(Money $money, string $currency, ?CarbonInterface $on = null, BigNumber|string|null $rate = null): Money
    {
        if ($money->getCurrency()->getCurrencyCode() === $currency) {
            return $money;
        }

        $inverse = BigRational::one()->dividedBy($rate ?? $this->rate($currency, $on));

        return $money->convertedTo($currency, $inverse, new DefaultContext, RoundingMode::HalfUp);
    }

    private function date(?CarbonInterface $on): string
    {
        $timezone = $this->current->require()->timezone;

        return ($on ?? now($timezone))->toDateString();
    }
}

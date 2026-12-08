<?php

namespace App\Models\Concerns;

use App\Support\Money\CurrencyConverter;
use App\Support\Money\MoneyCast;
use Brick\Math\BigDecimal;
use Brick\Money\Money;
use Illuminate\Database\Eloquent\Model;

/**
 * For documents in any currency with a fixed rate into the company's base
 * currency: `currency` (ISO code) and `exchange_rate` (base units per 1 unit).
 *
 * @property string $currency
 * @property string $exchange_rate
 *
 * @phpstan-require-extends Model
 */
trait HasExchangeRate
{
    public function isForeignCurrency(): bool
    {
        return $this->currency !== MoneyCast::baseCurrencyOf($this);
    }

    /**
     * An amount in the document's currency, in the base currency at the document's rate.
     */
    public function toBase(Money $money): Money
    {
        return app(CurrencyConverter::class)->toBase($money, rate: BigDecimal::of($this->exchange_rate));
    }

    /**
     * Upper-case the currency; the base currency always converts at 1. For saving hooks.
     */
    protected function normaliseCurrency(): void
    {
        $this->currency = strtoupper($this->currency);

        if (! $this->isForeignCurrency()) {
            $this->exchange_rate = '1';
        }
    }
}

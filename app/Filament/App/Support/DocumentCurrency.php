<?php

namespace App\Filament\App\Support;

use App\Support\Decimal;
use App\Support\Localization\Regions;
use App\Support\Money\CurrencyConverter;
use App\Support\Money\MissingExchangeRate;
use App\Support\Money\MoneyFormatter;
use Brick\Math\RoundingMode;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;

/**
 * The currency and exchange-rate fields of an order form (purchase or sale,
 * with an `ordered_on` date): picking a currency fills in the rate recorded
 * for the order date, and the rate is only asked for when the currency is
 * not the base one.
 */
final class DocumentCurrency
{
    /**
     * @param  string  $rateHelp  translation key of the rate's helper text (:currency, :base)
     * @return array{0: Select, 1: TextInput}
     */
    public static function fields(string $rateHelp): array
    {
        return [
            Select::make('currency')
                ->label(__('currency.fields.currency'))
                ->options(fn (): array => Regions::currencies())
                ->in(fn (): array => array_keys(Regions::currencies()))
                ->default(fn (): string => Tenant::baseCurrency())
                ->searchable()
                ->required()
                ->live()
                ->afterStateUpdated(fn (Set $set, Get $get, mixed $state) => $set('exchange_rate', self::rateFor((string) $state, $get('ordered_on')))),
            TextInput::make('exchange_rate')
                ->label(__('currency.exchange_rate'))
                ->helperText(fn (Get $get): string => __($rateHelp, [
                    'currency' => $get('currency') ?: '…',
                    'base' => Tenant::baseCurrency(),
                ]))
                ->visible(fn (Get $get): bool => filled($get('currency')) && $get('currency') !== Tenant::baseCurrency())
                ->required()
                ->inputMode('decimal')
                ->rule('numeric')
                ->rule('gt:0')
                ->maxValue(9_999_999_999)
                ->rule('decimal:0,10')
                ->suffix(fn (): string => Tenant::baseCurrency()),
        ];
    }

    /**
     * The rate recorded for the currency as of the date, or empty when there is none.
     */
    public static function rateFor(?string $currency, mixed $date): ?string
    {
        if (blank($currency) || $currency === Tenant::baseCurrency()) {
            return '1';
        }

        try {
            $rate = app(CurrencyConverter::class)->rate($currency, filled($date) ? CarbonImmutable::parse((string) $date) : null);
        } catch (MissingExchangeRate) {
            return null;
        }

        return Decimal::trim((string) $rate);
    }

    /**
     * A base-currency amount (a list price) in the form's currency at its
     * rate, rounded to that currency; null when the rate is not known yet.
     */
    public static function fromBase(Money $amount, mixed $currency, mixed $rate): ?string
    {
        if (blank($currency) || $currency === Tenant::baseCurrency()) {
            return (string) $amount->getAmount();
        }

        if (! is_numeric($rate) || (float) $rate <= 0) {
            return null;
        }

        return (string) $amount->getAmount()->dividedBy((string) $rate, MoneyFormatter::scale((string) $currency), RoundingMode::HalfUp);
    }
}

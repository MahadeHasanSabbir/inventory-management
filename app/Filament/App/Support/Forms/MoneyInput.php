<?php

namespace App\Filament\App\Support\Forms;

use App\Filament\App\Support\Tenant;
use App\Support\Money\MoneyFormatter;
use Filament\Forms\Components\TextInput;

/**
 * An amount in the company's base currency (or the one given), entered in major units ("12.50").
 * Decimals are limited to the currency's minor unit so nothing is rounded on save.
 */
final class MoneyInput
{
    public const int MAX = 9_999_999_999;

    public static function make(string $name, ?string $currency = null): TextInput
    {
        $currency ??= Tenant::baseCurrency();
        $scale = MoneyFormatter::scale($currency);

        return TextInput::make($name)
            ->prefix($currency)
            ->inputMode($scale > 0 ? 'decimal' : 'numeric')
            // Kept as a string (not numeric()) so the amount never passes through a float.
            ->rule('numeric')
            ->minValue(0)
            ->maxValue(self::MAX)
            ->rule('decimal:0,'.$scale)
            ->default('0');
    }
}

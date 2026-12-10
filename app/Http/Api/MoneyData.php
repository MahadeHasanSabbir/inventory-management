<?php

namespace App\Http\Api;

use App\Support\Money\MoneyFormatter;
use Brick\Money\Money;

/**
 * How the API writes money: {"amount": "12.50", "currency": "USD", "formatted": "$12.50"}.
 * The amount is a decimal string in major units, so no precision is lost.
 */
final class MoneyData
{
    /**
     * @return array{amount: string, currency: string, formatted: string}|null
     */
    public static function of(?Money $money): ?array
    {
        if ($money === null) {
            return null;
        }

        return [
            'amount' => (string) $money->getAmount(),
            'currency' => $money->getCurrency()->getCurrencyCode(),
            'formatted' => MoneyFormatter::format($money),
        ];
    }
}

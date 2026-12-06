<?php

namespace App\Support\Money;

use RuntimeException;

final class MissingExchangeRate extends RuntimeException
{
    public static function for(string $currency, string $date): self
    {
        return new self(__('currency.errors.missing_rate', ['currency' => $currency, 'date' => $date]));
    }
}

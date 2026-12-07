<?php

namespace App\Support;

/**
 * Display of stored decimal strings (rates, percentages, costs).
 */
final class Decimal
{
    /**
     * Without trailing zeros: "122.5000000000" → "122.5", "100" stays "100".
     */
    public static function trim(string $value): string
    {
        return str_contains($value, '.') ? rtrim(rtrim($value, '0'), '.') : $value;
    }
}

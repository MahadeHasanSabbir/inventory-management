<?php

namespace App\Support\Inventory;

use App\Services\Inventory\StockException;
use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;

/**
 * Stock quantities: decimal(15,3), never negative when entered.
 */
final class Quantity
{
    public const SCALE = 3;

    /**
     * Parse an entered quantity; throws "invalid_quantity" for junk, negatives and (unless allowed) zero.
     */
    public static function parse(string|int|BigDecimal|null $value, bool $allowZero = false): BigDecimal
    {
        try {
            $quantity = BigDecimal::of((string) ($value ?? 0))->toScale(self::SCALE);
        } catch (MathException) {
            throw StockException::because('invalid_quantity');
        }

        if ($quantity->isNegative() || ($quantity->isZero() && ! $allowZero)) {
            throw StockException::because('invalid_quantity');
        }

        return $quantity;
    }

    /**
     * "12", "2.75": stored quantities without trailing zeros.
     */
    public static function format(string|int|float|null $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        $formatted = rtrim(rtrim(number_format((float) $value, self::SCALE, '.', ''), '0'), '.');

        return $formatted === '-0' ? '0' : $formatted;
    }

    /**
     * "+5", "-2", "0": a change in stock.
     */
    public static function signed(string|int|float|null $value): string
    {
        return ((float) $value > 0 ? '+' : '').self::format($value);
    }
}

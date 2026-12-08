<?php

namespace App\Services\Forecasting;

use App\Support\Inventory\Quantity;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * How much to buy now so stock lasts until the next order arrives:
 *
 *   target    = velocity × (lead time + review period) + safety stock, at least the reorder point
 *   suggested = target − available − on order, never below zero
 *
 * Rounded up to whole units unless the item is sold in fractions.
 */
final class ReorderSuggester
{
    public function suggest(
        BigDecimal $velocity,
        int $leadTimeDays,
        int $reviewDays,
        BigDecimal $safetyStock,
        BigDecimal $reorderPoint,
        BigDecimal $available,
        BigDecimal $onOrder,
        bool $wholeUnits,
    ): BigDecimal {
        $target = BigDecimal::max(
            $velocity->multipliedBy($leadTimeDays + $reviewDays)->plus($safetyStock),
            $reorderPoint,
        );

        $shortfall = $target->minus($available)->minus($onOrder);

        if (! $shortfall->isPositive()) {
            return BigDecimal::zero()->toScale(Quantity::SCALE);
        }

        return $wholeUnits
            ? $shortfall->toScale(0, RoundingMode::Ceiling)->toScale(Quantity::SCALE)
            : $shortfall->toScale(Quantity::SCALE, RoundingMode::Ceiling);
    }

    /**
     * Longest cover worth telling apart (and what fits the column): years of stock all look alike.
     */
    public const string MAX_DAYS_OF_COVER = '9999.9';

    /**
     * Days the available stock lasts at the velocity; null when nothing sells.
     */
    public function daysOfCover(BigDecimal $available, BigDecimal $velocity): ?BigDecimal
    {
        if (! $velocity->isPositive()) {
            return null;
        }

        return BigDecimal::min(
            BigDecimal::max($available, BigDecimal::zero())->dividedBy($velocity, 1, RoundingMode::Down),
            BigDecimal::of(self::MAX_DAYS_OF_COVER),
        );
    }
}

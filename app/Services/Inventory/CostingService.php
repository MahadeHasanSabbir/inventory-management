<?php

namespace App\Services\Inventory;

use App\Models\ProductVariant;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Weighted-average cost per variant, in base-currency major units (scale 6).
 * Every receipt blends its cost in; issues go out at the current average.
 */
final class CostingService
{
    public const int SCALE = 6;

    /**
     * The cost to use when none is given: the average, or the variant's list cost before any receipt.
     */
    public function currentCost(ProductVariant $variant): BigDecimal
    {
        $average = BigDecimal::of($variant->avg_cost);

        return $average->isPositive()
            ? $average->toScale(self::SCALE)
            : $variant->cost->getAmount()->toScale(self::SCALE);
    }

    /**
     * New average after receiving $quantity at $unitCost onto $onHandBefore units.
     */
    public function blend(BigDecimal $average, BigDecimal $onHandBefore, BigDecimal $quantity, BigDecimal $unitCost): BigDecimal
    {
        // With no (or negative) stock before, the old average carries no weight.
        if (! $onHandBefore->isPositive()) {
            return $unitCost->toScale(self::SCALE);
        }

        $total = $onHandBefore->plus($quantity);

        return $average->multipliedBy($onHandBefore)
            ->plus($unitCost->multipliedBy($quantity))
            ->dividedBy($total, self::SCALE, RoundingMode::HalfUp);
    }
}

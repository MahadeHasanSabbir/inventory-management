<?php

namespace App\Events;

use Brick\Math\BigDecimal;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Stock of a variant changed. Quantities are the variant's total available
 * across all warehouses, before and after. Dispatched once the transaction commits.
 */
final class StockChanged implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly int $companyId,
        public readonly int $variantId,
        public readonly string $availableBefore,
        public readonly string $availableAfter,
        public readonly string $reorderPoint,
    ) {}

    /**
     * Available stock went from above the reorder point to at or below it.
     */
    public function crossedReorderPoint(): bool
    {
        $reorderPoint = BigDecimal::of($this->reorderPoint);

        return $reorderPoint->isPositive()
            && BigDecimal::of($this->availableBefore)->isGreaterThan($reorderPoint)
            && BigDecimal::of($this->availableAfter)->isLessThanOrEqualTo($reorderPoint);
    }
}

<?php

namespace App\Services\Forecasting;

use App\Enums\StockMovementType;
use App\Models\StockLevel;
use App\Models\StockMovement;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * Units sold per day at each warehouse, from the stock ledger: sales less
 * customer returns there. Transfers between warehouses are not demand.
 *
 * An item stocked at a warehouse more recently than a window is averaged over
 * the days it has been stocked there, so a new line (or a new shop) does not
 * look slow just for being new.
 */
final class VelocityCalculator
{
    public const int SHORT_WINDOW = 30;

    public const int LONG_WINDOW = 90;

    private const int SCALE = 4;

    /**
     * @param  list<int>  $variantIds
     * @return array<int, array<int, array{velocity_30d: BigDecimal, velocity_90d: BigDecimal, velocity: BigDecimal}>> variant id => warehouse id => velocity, for every warehouse the item has been stocked at
     */
    public function forVariants(array $variantIds, CarbonInterface $now): array
    {
        $shortFrom = $now->copy()->subDays(self::SHORT_WINDOW);

        $sold = [];

        StockMovement::query()
            ->whereIn('product_variant_id', $variantIds)
            ->whereIn('type', [StockMovementType::Sale, StockMovementType::SaleReturn])
            ->where('created_at', '>=', $now->copy()->subDays(self::LONG_WINDOW))
            ->groupBy('product_variant_id', 'warehouse_id')
            // Sales are negative movements and returns positive, so demand is minus the sum.
            ->selectRaw('product_variant_id, warehouse_id, -sum(quantity) as sold_long, -sum(case when created_at >= ? then quantity else 0 end) as sold_short', [$shortFrom])
            ->get()
            ->each(function (StockMovement $row) use (&$sold): void {
                $sold[$row->product_variant_id][$row->warehouse_id] = $row;
            });

        // A stock level row appears with the first movement of an item at a warehouse.
        $firstStocked = StockLevel::query()
            ->whereIn('product_variant_id', $variantIds)
            ->groupBy('product_variant_id', 'warehouse_id')
            ->selectRaw('product_variant_id, warehouse_id, min(created_at) as first_at')
            ->get();

        $velocities = [];

        foreach ($firstStocked as $first) {
            $row = $sold[$first->product_variant_id][$first->warehouse_id] ?? null;
            // Whole days stocked there (at least one).
            $daysStocked = max(1, (int) Carbon::parse((string) $first->getAttribute('first_at'))->diffInDays($now, true));

            $short = $this->perDay((string) ($row?->getAttribute('sold_short') ?? '0'), min(self::SHORT_WINDOW, $daysStocked));
            $long = $this->perDay((string) ($row?->getAttribute('sold_long') ?? '0'), min(self::LONG_WINDOW, $daysStocked));

            $velocities[$first->product_variant_id][$first->warehouse_id] = [
                'velocity_30d' => $short,
                'velocity_90d' => $long,
                // The 30-day figure is part of the 90-day one too, so recent weeks weigh more.
                'velocity' => $short->plus($long)->dividedBy(2, self::SCALE, RoundingMode::HalfUp),
            ];
        }

        return $velocities;
    }

    /**
     * For an item never stocked at a warehouse.
     *
     * @return array{velocity_30d: BigDecimal, velocity_90d: BigDecimal, velocity: BigDecimal}
     */
    public static function none(): array
    {
        $zero = BigDecimal::zero()->toScale(self::SCALE);

        return ['velocity_30d' => $zero, 'velocity_90d' => $zero, 'velocity' => $zero];
    }

    private function perDay(string $sold, int $days): BigDecimal
    {
        $sold = BigDecimal::max(BigDecimal::of($sold), BigDecimal::zero());

        return $sold->dividedBy($days, self::SCALE, RoundingMode::HalfUp);
    }
}

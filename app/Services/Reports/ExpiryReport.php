<?php

namespace App\Services\Reports;

use App\Models\Batch;
use App\Models\StockLevel;
use App\Support\Inventory\Quantity;
use App\Support\Money\MoneyFormatter;
use App\Support\Tenancy\CurrentCompany;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Lots in stock that expire within a number of days (or already have), per
 * warehouse, soonest first, with what they are worth at average cost.
 *
 * @phpstan-type ExpiryRow array{key: string, label: string, detail: string, lot: string, warehouse: string, expires_on: string, days_left: int, quantity: string, value: string}
 */
final class ExpiryReport
{
    public function __construct(private readonly CurrentCompany $current) {}

    /**
     * How many lots (per warehouse) in stock expire within $days, expired ones included.
     */
    public function count(int $days): int
    {
        return StockLevel::whereExpiringWithin(StockLevel::query(), $days)->count();
    }

    /**
     * @param  array{warehouse_id?: int|string|null, include_expired?: bool}  $filters
     * @return Collection<int, ExpiryRow>
     */
    public function rows(int $days, array $filters = []): Collection
    {
        $today = Batch::today()->toImmutable();
        $scale = MoneyFormatter::scale($this->current->require()->base_currency);

        return StockLevel::whereExpiringWithin(StockLevel::query(), $days)
            ->with(['variant.product', 'batch', 'warehouse'])
            ->when(! ($filters['include_expired'] ?? true), fn (Builder $query) => $query
                ->whereHas('batch', fn (Builder $batch) => $batch->whereDate('expires_on', '>=', $today->toDateString())))
            ->when($filters['warehouse_id'] ?? null, fn (Builder $query, int|string $id) => $query->where('warehouse_id', $id))
            ->get()
            ->map(function (StockLevel $level) use ($today, $scale): array {
                /** @var Batch $batch whereHas() above */
                $batch = $level->batch;
                $expiresOn = $batch->expires_on?->toImmutable() ?? $today;

                return [
                    'key' => (string) $level->id,
                    'label' => $level->variant->displayName(),
                    'detail' => $level->variant->sku,
                    'lot' => $batch->lot_number,
                    'warehouse' => $level->warehouse->name,
                    'expires_on' => $expiresOn->toDateString(),
                    'days_left' => (int) $today->diffInDays($expiresOn, false),
                    'quantity' => (string) BigDecimal::of($level->on_hand)->toScale(Quantity::SCALE),
                    'value' => (string) BigDecimal::of($level->on_hand)->multipliedBy($level->variant->avg_cost)->toScale($scale, RoundingMode::HalfUp),
                ];
            })
            ->sortBy([['expires_on', 'asc'], ['label', 'asc']])
            ->values();
    }
}

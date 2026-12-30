<?php

namespace App\Services\Reports;

use App\Models\StockLevel;
use App\Support\Inventory\Quantity;
use App\Support\Money\MoneyFormatter;
use App\Support\Tenancy\CurrentCompany;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * What the stock on hand is worth now, at each item's weighted average cost
 * in the base currency. Only items whose stock is tracked.
 *
 * @phpstan-type ValuationRow array{key: string, label: string, detail: string|null, quantity: string, avg_cost: string|null, value: string}
 */
final class StockValuationReport
{
    public const GROUPS = ['item', 'warehouse', 'category'];

    public function __construct(private readonly CurrentCompany $current) {}

    /**
     * All tracked stock on hand, at average cost, in base-currency units.
     */
    public function total(): BigDecimal
    {
        $value = $this->query()->sum(DB::raw('stock_levels.on_hand * product_variants.avg_cost'));

        return BigDecimal::of((string) $value)
            ->toScale(MoneyFormatter::scale($this->current->require()->base_currency), RoundingMode::HalfUp);
    }

    /**
     * One row per item, warehouse or category holding stock, most valuable first.
     *
     * @param  array{warehouse_id?: int|string|null}  $filters
     * @return Collection<int, ValuationRow>
     */
    public function rows(string $group, array $filters = []): Collection
    {
        $expression = match ($group) {
            'item' => 'stock_levels.product_variant_id',
            'warehouse' => 'stock_levels.warehouse_id',
            'category' => 'products.category_id',
            default => throw new InvalidArgumentException("Unknown valuation report group [{$group}]."),
        };

        $results = $this->query()
            ->when($filters['warehouse_id'] ?? null, fn (Builder $query, int|string $id) => $query->where('stock_levels.warehouse_id', $id))
            ->selectRaw($expression.' as group_key')
            ->selectRaw('sum(stock_levels.on_hand) as quantity')
            ->selectRaw('sum(stock_levels.on_hand * product_variants.avg_cost) as value')
            ->groupBy('group_key')
            ->havingRaw('sum(stock_levels.on_hand) <> 0')
            ->toBase()
            ->get();

        $labels = ReportLabels::for($group, $results->pluck('group_key')->filter(fn ($key): bool => $key !== null)->all());
        $scale = MoneyFormatter::scale($this->current->require()->base_currency);

        return $results
            ->map(function (object $result) use ($group, $labels, $scale): array {
                $key = $result->group_key === null ? '' : (string) $result->group_key;
                [$label, $detail] = $labels[$key] ?? [ReportLabels::fallback($group, $key), null];
                $quantity = BigDecimal::of((string) $result->quantity);
                $value = BigDecimal::of((string) $result->value);

                return [
                    'key' => $key === '' ? 'none' : $key,
                    'label' => $label,
                    'detail' => $detail,
                    'quantity' => (string) $quantity->toScale(Quantity::SCALE, RoundingMode::HalfUp),
                    // Only an item has one cost per unit.
                    'avg_cost' => $group === 'item' ? (string) $value->dividedBy($quantity, 6, RoundingMode::HalfUp) : null,
                    'value' => (string) $value->toScale($scale, RoundingMode::HalfUp),
                ];
            })
            ->sortByDesc(fn (array $row): float => (float) $row['value'])
            ->values();
    }

    /**
     * Stock levels of items whose stock is tracked, with the item's average cost at hand.
     *
     * @return Builder<StockLevel>
     */
    private function query(): Builder
    {
        return StockLevel::query()
            ->join('product_variants', 'product_variants.id', '=', 'stock_levels.product_variant_id')
            ->join('products', 'products.id', '=', 'product_variants.product_id')
            ->where('products.track_stock', true);
    }
}

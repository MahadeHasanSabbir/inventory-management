<?php

namespace App\Services\Reports;

use App\Enums\SalesOrderStatus;
use App\Models\SalesOrderItem;
use App\Support\Inventory\Quantity;
use App\Support\Money\MoneyFormatter;
use App\Support\Tenancy\CurrentCompany;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use InvalidArgumentException;

/**
 * Sales, cost of goods and gross profit of the current company, in its base
 * currency, from orders that have shipped (fulfilled or completed).
 *
 * Sales are counted on the order's date. Returns are taken off the order
 * they came from, so a period's figures are net of everything returned
 * since:
 *   revenue = (quantity − returned) × unit price × (1 − discount) × order rate, before tax
 *   cost    = (quantity − restocked) × cost per unit as shipped
 * Goods written off on return stay in the cost: they are a loss.
 *
 * @phpstan-type SalesRow array{key: string, label: string, detail: string|null, orders: int, quantity: string, revenue: string, cost: string, profit: string, margin: string|null}
 */
final class SalesReport
{
    /**
     * What rows can be grouped by: the first three are periods.
     */
    public const GROUPS = ['day', 'week', 'month', 'item', 'category', 'customer', 'warehouse', 'channel'];

    private const PERIOD_GROUPS = ['day', 'week', 'month'];

    public function __construct(private readonly CurrentCompany $current) {}

    /**
     * The whole period in one row.
     *
     * @param  array{warehouse_id?: int|string|null, channel?: string|null}  $filters
     * @return SalesRow
     */
    public function totals(ReportPeriod $period, array $filters = []): array
    {
        return $this->row('total', '', null, $this->query($period, $filters)->toBase()->first());
    }

    /**
     * Rows added up into one. Exact only for groups each order falls into
     * once (periods, customer, warehouse, channel): an order spread over
     * several items or categories would be counted in each.
     *
     * @param  iterable<SalesRow>  $rows
     * @return SalesRow
     */
    public function combine(iterable $rows): array
    {
        $sum = ['orders' => 0, 'quantity' => BigDecimal::zero(), 'revenue' => BigDecimal::zero(), 'cost' => BigDecimal::zero()];

        foreach ($rows as $row) {
            $sum['orders'] += $row['orders'];
            $sum['quantity'] = $sum['quantity']->plus($row['quantity']);
            $sum['revenue'] = $sum['revenue']->plus($row['revenue']);
            $sum['cost'] = $sum['cost']->plus($row['cost']);
        }

        return $this->row('total', '', null, (object) $sum);
    }

    /**
     * Whether combine() gives exact totals for rows of this group.
     */
    public static function combinable(string $group): bool
    {
        return in_array($group, ['day', 'week', 'month', 'customer', 'warehouse', 'channel'], true);
    }

    /**
     * One row per day, week, month, item, category, customer, warehouse or
     * channel with sales in the period. Periods come oldest first, the
     * others biggest seller first.
     *
     * @param  array{warehouse_id?: int|string|null, channel?: string|null}  $filters
     * @return Collection<int, SalesRow>
     */
    public function rows(ReportPeriod $period, string $group, array $filters = []): Collection
    {
        $expression = $this->groupExpression($group);
        $query = $this->query($period, $filters);

        if ($group === 'category') {
            $query->join('product_variants', 'product_variants.id', '=', 'sales_order_items.product_variant_id')
                ->join('products', 'products.id', '=', 'product_variants.product_id');
        }

        $results = $query
            ->selectRaw($expression.' as group_key')
            ->groupBy('group_key')
            ->toBase()
            ->get();

        $keys = $results->pluck('group_key')->filter(fn ($key): bool => $key !== null)->all();
        $labels = ReportLabels::for($group, $keys);

        $rows = $results->map(function (object $result) use ($group, $labels): array {
            $key = $result->group_key === null ? '' : (string) $result->group_key;
            [$label, $detail] = $labels[$key] ?? [ReportLabels::fallback($group, $key), null];

            return $this->row($key === '' ? 'none' : $key, $label, $detail, $result);
        });

        return in_array($group, self::PERIOD_GROUPS, true)
            ? $rows->sortBy('key')->values()
            : $rows->sortByDesc(fn (array $row): float => (float) $row['revenue'])->values();
    }

    /**
     * @param  array{warehouse_id?: int|string|null, channel?: string|null}  $filters
     * @return Builder<SalesOrderItem>
     */
    private function query(ReportPeriod $period, array $filters): Builder
    {
        $sold = '(sales_order_items.quantity - sales_order_items.returned_quantity)';

        return SalesOrderItem::query()
            ->join('sales_orders', 'sales_orders.id', '=', 'sales_order_items.sales_order_id')
            ->whereIn('sales_orders.status', [SalesOrderStatus::Fulfilled->value, SalesOrderStatus::Completed->value])
            ->whereBetween('sales_orders.ordered_on', [$period->from->toDateString(), $period->to->toDateString()])
            ->when($filters['warehouse_id'] ?? null, fn (Builder $query, int|string $id) => $query->where('sales_orders.warehouse_id', $id))
            ->when($filters['channel'] ?? null, fn (Builder $query, string $channel) => $query->where('sales_orders.channel', $channel))
            ->selectRaw('count(distinct sales_orders.id) as orders')
            ->selectRaw("coalesce(sum({$sold}), 0) as quantity")
            ->selectRaw("coalesce(sum({$sold} * sales_order_items.unit_price * (100 - sales_order_items.discount_rate) / 100 * sales_orders.exchange_rate), 0) as revenue")
            // Goods put back into stock are no longer a cost; per line, so only this period's lines are looked at.
            ->selectRaw('coalesce(sum((sales_order_items.quantity - coalesce((select sum(sales_return_items.quantity) from sales_return_items where sales_return_items.sales_order_item_id = sales_order_items.id and sales_return_items.restock = 1), 0)) * coalesce(sales_order_items.unit_cost, 0)), 0) as cost');
    }

    private function groupExpression(string $group): string
    {
        return match ($group) {
            'day' => 'sales_orders.ordered_on',
            // The Monday each date's week starts on.
            'week' => 'date_sub(sales_orders.ordered_on, interval weekday(sales_orders.ordered_on) day)',
            'month' => "date_format(sales_orders.ordered_on, '%Y-%m-01')",
            'item' => 'sales_order_items.product_variant_id',
            'category' => 'products.category_id',
            'customer' => 'sales_orders.customer_id',
            'warehouse' => 'sales_orders.warehouse_id',
            'channel' => 'sales_orders.channel',
            default => throw new InvalidArgumentException("Unknown sales report group [{$group}]."),
        };
    }

    /**
     * @return SalesRow
     */
    private function row(string $key, string $label, ?string $detail, ?object $result): array
    {
        $scale = MoneyFormatter::scale($this->current->require()->base_currency);
        $revenue = BigDecimal::of((string) ($result->revenue ?? '0'))->toScale($scale, RoundingMode::HalfUp);
        $cost = BigDecimal::of((string) ($result->cost ?? '0'))->toScale($scale, RoundingMode::HalfUp);
        $profit = $revenue->minus($cost);

        return [
            'key' => $key,
            'label' => $label,
            'detail' => $detail,
            'orders' => (int) ($result->orders ?? 0),
            'quantity' => (string) BigDecimal::of((string) ($result->quantity ?? '0'))->toScale(Quantity::SCALE, RoundingMode::HalfUp),
            'revenue' => (string) $revenue,
            'cost' => (string) $cost,
            'profit' => (string) $profit,
            'margin' => $revenue->isZero() ? null : (string) $profit->multipliedBy(100)->dividedBy($revenue, 1, RoundingMode::HalfUp),
        ];
    }
}

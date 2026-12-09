<?php

namespace App\Filament\App\Widgets;

use App\Filament\App\Pages\Reports\SalesReportPage;
use App\Filament\App\Support\Tenant;
use App\Services\Reports\ReportPeriod;
use App\Services\Reports\SalesReport;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * Today's sales, the last 30 days against the 30 before and the same days a
 * year ago, and gross profit, in the base currency.
 */
class SalesOverview extends StatsOverviewWidget
{
    protected static ?int $sort = 1;

    protected ?string $pollingInterval = null;

    public static function canView(): bool
    {
        return Tenant::allows('reports.view');
    }

    protected function getStats(): array
    {
        $report = app(SalesReport::class);
        $today = Tenant::company()->today();
        $period = ReportPeriod::lastDays($today, 30);

        // Each order has one date, so the days add up to the period and today is one of them.
        $days = $report->rows($period, 'day')->keyBy('key');
        $current = $report->combine($days);
        $todays = $report->combine($days->only($today->toDateString()));
        $previous = $report->totals($period->previous());
        $lastYear = $report->totals($period->yearEarlier());
        $url = SalesReportPage::getUrl();

        $change = self::change($current['revenue'], $previous['revenue']);
        $yearOnYear = self::change($current['revenue'], $lastYear['revenue']);

        return [
            Stat::make(__('reports.dashboard.today'), Tenant::money($todays['revenue']))
                ->description(trans_choice('reports.dashboard.orders', $todays['orders'], ['count' => $todays['orders']]))
                ->icon(Heroicon::OutlinedShoppingBag)
                ->url($url),
            Stat::make(__('reports.dashboard.last_30_days'), Tenant::money($current['revenue']))
                ->description($change === null
                    ? __('reports.dashboard.no_comparison')
                    : __('reports.dashboard.vs_previous', ['change' => self::percent($change)]))
                ->descriptionIcon(self::trendIcon($change))
                ->color(self::trendColor($change))
                ->chart(array_map(fn (string $date): float => (float) ($days[$date]['revenue'] ?? 0), $period->dates()))
                ->url($url),
            Stat::make(__('reports.dashboard.gross_profit'), Tenant::money($current['profit']))
                ->description(__('reports.dashboard.margin', ['margin' => $current['margin'] ?? '0']))
                ->color(BigDecimal::of($current['profit'])->isNegative() ? 'danger' : 'gray')
                ->url($url),
            Stat::make(__('reports.dashboard.year_on_year'), $yearOnYear === null ? __('reports.none') : self::percent($yearOnYear))
                ->description(__('reports.dashboard.last_year', ['amount' => Tenant::money($lastYear['revenue'])]))
                ->descriptionIcon(self::trendIcon($yearOnYear))
                ->color(self::trendColor($yearOnYear)),
        ];
    }

    /**
     * The change in percent, to one decimal; null when there is nothing to compare with.
     */
    private static function change(string $current, string $previous): ?BigDecimal
    {
        $before = BigDecimal::of($previous);

        return $before->isPositive()
            ? BigDecimal::of($current)->minus($before)->multipliedBy(100)->dividedBy($before, 1, RoundingMode::HalfUp)
            : null;
    }

    /**
     * "+12.5%" or "−3.0%".
     */
    private static function percent(BigDecimal $change): string
    {
        return ($change->isNegative() ? '−'.$change->abs() : '+'.$change).'%';
    }

    private static function trendIcon(?BigDecimal $change): ?Heroicon
    {
        return match (true) {
            $change === null => null,
            $change->isNegative() => Heroicon::ArrowTrendingDown,
            default => Heroicon::ArrowTrendingUp,
        };
    }

    private static function trendColor(?BigDecimal $change): string
    {
        return match (true) {
            $change === null => 'gray',
            $change->isNegative() => 'danger',
            default => 'success',
        };
    }
}

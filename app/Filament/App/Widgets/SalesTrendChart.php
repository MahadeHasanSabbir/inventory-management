<?php

namespace App\Filament\App\Widgets;

use App\Filament\App\Support\Tenant;
use App\Services\Reports\ReportPeriod;
use App\Services\Reports\SalesReport;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Filament\Widgets\ChartWidget;

/**
 * Revenue and gross profit per day (or per week over 90 days), base currency.
 */
class SalesTrendChart extends ChartWidget
{
    protected static ?int $sort = 3;

    protected int|string|array $columnSpan = 'full';

    protected ?string $maxHeight = '280px';

    protected ?string $pollingInterval = null;

    public ?string $filter = '30';

    public static function canView(): bool
    {
        return Tenant::allows('reports.view');
    }

    public function getHeading(): string
    {
        return __('reports.dashboard.trend');
    }

    protected function getFilters(): ?array
    {
        return [
            '7' => __('reports.dashboard.days', ['days' => 7]),
            '30' => __('reports.dashboard.days', ['days' => 30]),
            '90' => __('reports.dashboard.days', ['days' => 90]),
        ];
    }

    protected function getType(): string
    {
        return 'line';
    }

    protected function getData(): array
    {
        $days = in_array($this->filter, ['7', '30', '90'], true) ? (int) $this->filter : 30;
        $period = ReportPeriod::lastDays(Tenant::company()->today(), $days);
        // A point a day for a week or a month; a point a week over a quarter.
        $group = $days > 30 ? 'week' : 'day';
        $rows = app(SalesReport::class)->rows($period, $group)->keyBy('key');

        $keys = $group === 'day'
            ? $period->dates()
            : collect($period->dates())
                ->map(fn (string $date): string => CarbonImmutable::parse($date)->startOfWeek(CarbonInterface::MONDAY)->toDateString())
                ->unique()
                ->values()
                ->all();

        return [
            'datasets' => [
                [
                    'label' => __('reports.fields.revenue'),
                    'data' => array_map(fn (string $key): float => (float) ($rows[$key]['revenue'] ?? 0), $keys),
                    'borderColor' => '#6366f1',
                    'backgroundColor' => 'rgba(99, 102, 241, 0.1)',
                    'fill' => true,
                    'tension' => 0.3,
                ],
                [
                    'label' => __('reports.fields.profit'),
                    'data' => array_map(fn (string $key): float => (float) ($rows[$key]['profit'] ?? 0), $keys),
                    'borderColor' => '#10b981',
                    'backgroundColor' => 'rgba(16, 185, 129, 0.1)',
                    'tension' => 0.3,
                ],
            ],
            'labels' => array_map(fn (string $key): string => CarbonImmutable::parse($key)->translatedFormat('j M'), $keys),
        ];
    }

    protected function getOptions(): array
    {
        return [
            'scales' => [
                'x' => ['ticks' => ['maxTicksLimit' => 8, 'maxRotation' => 0]],
                'y' => ['beginAtZero' => true, 'ticks' => ['maxTicksLimit' => 6]],
            ],
            'plugins' => ['legend' => ['position' => 'bottom']],
        ];
    }
}

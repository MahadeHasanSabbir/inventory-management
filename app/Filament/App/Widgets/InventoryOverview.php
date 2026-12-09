<?php

namespace App\Filament\App\Widgets;

use App\Filament\App\Pages\Reports\ExpiryReportPage;
use App\Filament\App\Pages\Reports\StockValuationPage;
use App\Filament\App\Resources\ReorderSuggestions\ReorderSuggestionResource;
use App\Filament\App\Resources\StockLevels\StockLevelResource;
use App\Filament\App\Support\Tenant;
use App\Models\ProductVariant;
use App\Models\VariantMetric;
use App\Services\Reports\ExpiryReport;
use App\Services\Reports\StockValuationReport;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * Stock at a glance: what it is worth, what is running low, what is about to
 * expire and what to reorder. Each figure shows only to those allowed to see it.
 */
class InventoryOverview extends StatsOverviewWidget
{
    protected static ?int $sort = 2;

    protected ?string $pollingInterval = null;

    public static function canView(): bool
    {
        return StockLevelResource::canViewAny() || ReorderSuggestionResource::canViewAny();
    }

    protected function getStats(): array
    {
        $stats = [];

        if (Tenant::allows('reports.view')) {
            $stats[] = Stat::make(__('reports.dashboard.stock_value'), Tenant::money(app(StockValuationReport::class)->total()))
                ->description(__('reports.dashboard.at_average_cost'))
                ->icon(Heroicon::OutlinedBanknotes)
                ->url(StockValuationPage::getUrl());
        }

        if (StockLevelResource::canViewAny()) {
            $low = ProductVariant::whereLowStock(ProductVariant::query())->count();
            $days = Tenant::company()->expiryAlertDays();
            $expiring = app(ExpiryReport::class)->count($days);

            $stats[] = Stat::make(__('reports.dashboard.low_stock'), (string) $low)
                ->description(__('reports.dashboard.low_stock_hint'))
                ->icon(Heroicon::OutlinedExclamationTriangle)
                ->color($low > 0 ? 'danger' : 'gray')
                ->url(StockLevelResource::getUrl());
            $stats[] = Stat::make(__('reports.dashboard.expiring'), (string) $expiring)
                ->description(trans_choice('reports.dashboard.expiring_hint', $days, ['days' => $days]))
                ->icon(Heroicon::OutlinedCalendarDays)
                ->color($expiring > 0 ? 'warning' : 'gray')
                ->url(ExpiryReportPage::getUrl());
        }

        if (ReorderSuggestionResource::canViewAny()) {
            $reorder = VariantMetric::whereNeedsReorder(VariantMetric::query())->count();

            $stats[] = Stat::make(__('reports.dashboard.reorder'), (string) $reorder)
                ->description(__('reports.dashboard.reorder_hint'))
                ->icon(Heroicon::OutlinedLightBulb)
                ->color($reorder > 0 ? 'warning' : 'gray')
                ->url(ReorderSuggestionResource::getUrl());
        }

        return $stats;
    }
}

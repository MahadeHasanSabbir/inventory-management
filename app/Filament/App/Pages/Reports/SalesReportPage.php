<?php

namespace App\Filament\App\Pages\Reports;

use App\Enums\SalesChannel;
use App\Filament\App\Support\Tenant;
use App\Services\Reports\SalesReport;
use App\Support\Inventory\Quantity;
use BackedEnum;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Collection;

/**
 * Sales, cost and gross profit for a period, by day, week, month, item,
 * category, customer, warehouse or channel.
 */
class SalesReportPage extends ReportPage
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPresentationChartLine;

    protected static ?int $navigationSort = 10;

    protected static ?string $slug = 'reports/sales';

    public static function getNavigationLabel(): string
    {
        return __('reports.sales.navigation');
    }

    public function getTitle(): string
    {
        return __('reports.sales.title');
    }

    public function table(Table $table): Table
    {
        return $this->reportTable($table)
            ->description(fn (): string => $this->summary())
            ->columns([
                TextColumn::make('label')
                    ->label(fn (): string => $this->groupLabel())
                    ->description(fn (array $record): ?string => $record['detail'])
                    ->sortable()
                    ->wrap(),
                TextColumn::make('orders')
                    ->label(__('reports.fields.orders'))
                    ->numeric()
                    ->sortable()
                    ->alignEnd()
                    ->visibleFrom('md'),
                TextColumn::make('quantity')
                    ->label(__('reports.fields.quantity'))
                    ->formatStateUsing(fn ($state): string => Quantity::format((string) $state))
                    ->sortable()
                    ->alignEnd()
                    ->visibleFrom('lg'),
                TextColumn::make('revenue')
                    ->label(__('reports.fields.revenue'))
                    ->formatStateUsing(fn ($state): string => Tenant::money((string) $state))
                    ->sortable()
                    ->alignEnd(),
                TextColumn::make('cost')
                    ->label(__('reports.fields.cost'))
                    ->formatStateUsing(fn ($state): string => Tenant::money((string) $state))
                    ->sortable()
                    ->alignEnd()
                    ->visibleFrom('lg'),
                TextColumn::make('profit')
                    ->label(__('reports.fields.profit'))
                    ->formatStateUsing(fn ($state): string => Tenant::money((string) $state))
                    ->color(fn ($state): ?string => (float) $state < 0 ? 'danger' : null)
                    ->sortable()
                    ->alignEnd()
                    ->visibleFrom('sm'),
                TextColumn::make('margin')
                    ->label(__('reports.fields.margin'))
                    ->formatStateUsing(fn ($state): string => $state.'%')
                    ->placeholder(__('reports.none'))
                    ->sortable()
                    ->alignEnd()
                    ->visibleFrom('md'),
            ])
            ->filters([
                self::periodFilter(),
                self::groupFilter(),
                self::warehouseFilter(),
                SelectFilter::make('channel')
                    ->label(__('reports.fields.channel'))
                    ->options(SalesChannel::class),
            ])
            ->emptyStateHeading(__('reports.sales.empty'))
            ->emptyStateIcon(Heroicon::OutlinedPresentationChartLine);
    }

    protected static function groupKeys(): array
    {
        return SalesReport::GROUPS;
    }

    protected function rows(array $filters): Collection
    {
        return app(SalesReport::class)->rows(self::periodOf($filters), self::groupOf($filters), self::criteria($filters));
    }

    protected function exportColumns(): array
    {
        $currency = ' ('.Tenant::baseCurrency().')';

        return [
            'label' => $this->groupLabel(),
            'detail' => __('reports.fields.detail'),
            'orders' => __('reports.fields.orders'),
            'quantity' => __('reports.fields.quantity'),
            'revenue' => __('reports.fields.revenue').$currency,
            'cost' => __('reports.fields.cost').$currency,
            'profit' => __('reports.fields.profit').$currency,
            'margin' => __('reports.fields.margin').' %',
        ];
    }

    protected function numericColumns(): array
    {
        return ['orders', 'quantity', 'revenue', 'cost', 'profit', 'margin'];
    }

    protected function exportName(): string
    {
        return 'sales-report';
    }

    /**
     * "Revenue BDT 1,200.00 · Cost … · Profit … (25.0%) · 14 orders" for the period.
     */
    private function summary(): string
    {
        $filters = $this->tableFilters ?? [];
        $period = self::periodOf($filters);
        $report = app(SalesReport::class);
        // The rows on screen add up to the totals unless an order spans several of them.
        $totals = SalesReport::combinable(self::groupOf($filters))
            ? $report->combine($this->currentRows())
            : $report->totals($period, self::criteria($filters));

        return __('reports.sales.summary', [
            'from' => $period->from->translatedFormat('j M Y'),
            'to' => $period->to->translatedFormat('j M Y'),
            'revenue' => Tenant::money($totals['revenue']),
            'cost' => Tenant::money($totals['cost']),
            'profit' => Tenant::money($totals['profit']),
            'margin' => $totals['margin'] ?? '0',
            'orders' => $totals['orders'],
        ]);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{warehouse_id: int|string|null, channel: string|null}
     */
    private static function criteria(array $filters): array
    {
        return [
            'warehouse_id' => $filters['warehouse_id']['value'] ?? null,
            'channel' => $filters['channel']['value'] ?? null,
        ];
    }
}

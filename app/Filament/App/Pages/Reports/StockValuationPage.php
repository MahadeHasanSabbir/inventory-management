<?php

namespace App\Filament\App\Pages\Reports;

use App\Filament\App\Support\Tenant;
use App\Services\Reports\StockValuationReport;
use App\Support\Inventory\Quantity;
use App\Support\Money\MoneyFormatter;
use BackedEnum;
use Brick\Math\BigDecimal;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Collection;

/**
 * What the stock on hand is worth now at average cost, by item, warehouse or category.
 */
class StockValuationPage extends ReportPage
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static ?int $navigationSort = 20;

    protected static ?string $slug = 'reports/stock-value';

    public static function getNavigationLabel(): string
    {
        return __('reports.valuation.navigation');
    }

    public function getTitle(): string
    {
        return __('reports.valuation.title');
    }

    public function table(Table $table): Table
    {
        return $this->reportTable($table)
            ->description(fn (): string => __('reports.valuation.summary', [
                'value' => Tenant::money($this->currentRows()->reduce(fn (BigDecimal $sum, array $row): BigDecimal => $sum->plus($row['value']), BigDecimal::zero())),
            ]))
            ->columns([
                TextColumn::make('label')
                    ->label(fn (): string => $this->groupLabel())
                    ->description(fn (array $record): ?string => $record['detail'])
                    ->sortable()
                    ->wrap(),
                TextColumn::make('quantity')
                    ->label(__('reports.fields.on_hand'))
                    ->formatStateUsing(fn ($state): string => Quantity::format((string) $state))
                    ->sortable()
                    ->alignEnd()->visibleFrom('sm'),
                TextColumn::make('avg_cost')
                    ->label(__('reports.fields.avg_cost'))
                    ->formatStateUsing(fn ($state): string => MoneyFormatter::unitAmount((string) $state, Tenant::baseCurrency()))
                    ->placeholder(__('reports.none'))
                    ->sortable()
                    ->alignEnd()
                    ->visibleFrom('md'),
                TextColumn::make('value')
                    ->label(__('reports.fields.value'))
                    ->formatStateUsing(fn ($state): string => Tenant::money((string) $state))
                    ->sortable()
                    ->alignEnd(),
            ])
            ->filters([
                self::groupFilter(),
                self::warehouseFilter(),
            ])
            ->emptyStateHeading(__('reports.valuation.empty'))
            ->emptyStateIcon(Heroicon::OutlinedBanknotes);
    }

    protected static function groupKeys(): array
    {
        return StockValuationReport::GROUPS;
    }

    protected function rows(array $filters): Collection
    {
        return app(StockValuationReport::class)->rows(self::groupOf($filters), [
            'warehouse_id' => $filters['warehouse_id']['value'] ?? null,
        ]);
    }

    protected function exportColumns(): array
    {
        $currency = ' ('.Tenant::baseCurrency().')';

        return [
            'label' => $this->groupLabel(),
            'detail' => __('reports.fields.detail'),
            'quantity' => __('reports.fields.on_hand'),
            'avg_cost' => __('reports.fields.avg_cost').$currency,
            'value' => __('reports.fields.value').$currency,
        ];
    }

    protected function numericColumns(): array
    {
        return ['quantity', 'avg_cost', 'value'];
    }

    protected function exportName(): string
    {
        return 'stock-value';
    }
}

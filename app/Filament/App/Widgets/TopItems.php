<?php

namespace App\Filament\App\Widgets;

use App\Filament\App\Support\Tenant;
use App\Services\Reports\ReportPeriod;
use App\Services\Reports\SalesReport;
use App\Support\Inventory\Quantity;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

/**
 * The best sellers of the last 30 days by revenue.
 */
class TopItems extends TableWidget
{
    protected static ?int $sort = 4;

    protected int|string|array $columnSpan = ['md' => 2, 'xl' => 1];

    public static function canView(): bool
    {
        return Tenant::allows('reports.view');
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading(__('reports.dashboard.top_items'))
            ->records(fn (): array => app(SalesReport::class)
                ->rows(ReportPeriod::lastDays(Tenant::company()->today(), 30), 'item')
                ->take(5)
                ->keyBy('key')
                ->all())
            ->paginated(false)
            ->columns([
                TextColumn::make('label')
                    ->label(__('reports.fields.item'))
                    ->description(fn (array $record): ?string => $record['detail'])
                    ->wrap(),
                TextColumn::make('quantity')
                    ->label(__('reports.fields.quantity'))
                    ->formatStateUsing(fn ($state): string => Quantity::format((string) $state))
                    ->alignEnd()
                    ->visibleFrom('sm'),
                TextColumn::make('revenue')
                    ->label(__('reports.fields.revenue'))
                    ->formatStateUsing(fn ($state): string => Tenant::money((string) $state))
                    ->alignEnd(),
                TextColumn::make('profit')
                    ->label(__('reports.fields.profit'))
                    ->formatStateUsing(fn ($state): string => Tenant::money((string) $state))
                    ->alignEnd()
                    ->visibleFrom('md'),
            ])
            ->emptyStateHeading(__('reports.sales.empty'));
    }
}

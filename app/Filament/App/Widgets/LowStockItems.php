<?php

namespace App\Filament\App\Widgets;

use App\Filament\App\Resources\StockLevels\StockLevelResource;
use App\Models\ProductVariant;
use App\Support\Inventory\Quantity;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

/**
 * Items whose stock across all warehouses is at or below the reorder point,
 * emptiest first.
 */
class LowStockItems extends TableWidget
{
    protected static ?int $sort = 5;

    protected int|string|array $columnSpan = ['md' => 2, 'xl' => 1];

    public static function canView(): bool
    {
        return StockLevelResource::canViewAny();
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading(__('reports.dashboard.low_stock'))
            ->query(fn () => ProductVariant::whereLowStock(ProductVariant::query())
                ->with('product')
                ->withSum('stockLevels as available_total', 'available'))
            ->defaultSort('available_total')
            ->paginated([5])
            ->columns([
                TextColumn::make('item')
                    ->label(__('reports.fields.item'))
                    ->state(fn (ProductVariant $record): string => $record->displayName())
                    ->description(fn (ProductVariant $record): string => $record->sku)
                    ->wrap(),
                TextColumn::make('available_total')
                    ->label(__('reports.fields.available'))
                    ->formatStateUsing(fn ($state): string => Quantity::format((string) ($state ?? '0')))
                    ->default('0')
                    ->color('danger')
                    ->alignEnd(),
                TextColumn::make('reorder_point')
                    ->label(__('reports.fields.reorder_point'))
                    ->formatStateUsing(fn ($state): string => Quantity::format((string) $state))
                    ->alignEnd(),
            ])
            ->emptyStateHeading(__('reports.dashboard.no_low_stock'));
    }
}

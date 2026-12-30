<?php

namespace App\Filament\App\Resources\StockLevels;

use App\Filament\App\Resources\StockLevels\Pages\ListStockLevels;
use App\Filament\App\Resources\StockMovements\StockMovementResource;
use App\Filament\App\Support\Tenant;
use App\Models\Batch;
use App\Models\ProductVariant;
use App\Models\StockLevel;
use App\Support\Inventory\Quantity;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * What is where: one row per item, warehouse and batch. Read-only.
 */
class StockLevelResource extends Resource
{
    protected static ?string $model = StockLevel::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCube;

    protected static ?int $navigationSort = 10;

    protected static ?string $slug = 'stock';

    public static function getNavigationGroup(): ?string
    {
        return __('navigation.inventory');
    }

    public static function getModelLabel(): string
    {
        return __('inventory.stock_level');
    }

    public static function getPluralModelLabel(): string
    {
        return __('inventory.stock_levels');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['variant.product', 'warehouse', 'batch']))
            ->defaultSort('product_variant_id')
            ->columns([
                TextColumn::make('item')
                    ->label(__('inventory.fields.item'))
                    ->state(fn (StockLevel $record): string => $record->variant->displayName())
                    ->description(fn (StockLevel $record): string => $record->variant->sku)
                    ->wrap()
                    ->searchable(query: fn (Builder $query, string $search) => $query->where(fn (Builder $query) => $query
                        ->whereHas('variant', fn (Builder $variant) => ProductVariant::whereMatching($variant, $search))
                        ->orWhereHas('batch', fn (Builder $batch) => $batch->where('lot_number', $search)))),
                TextColumn::make('warehouse.name')
                    ->label(__('inventory.fields.warehouse'))
                    ->visibleFrom('md'),
                TextColumn::make('batch.lot_number')
                    ->label(__('inventory.fields.batch'))
                    ->description(fn (StockLevel $record): ?string => $record->batch?->expires_on?->toDateString())
                    ->color(fn (StockLevel $record): ?string => $record->batch?->expiryColor())
                    ->placeholder(__('inventory.none'))
                    ->visibleFrom('sm'),
                TextColumn::make('on_hand')
                    ->label(__('inventory.fields.on_hand'))
                    ->formatStateUsing(fn ($state): string => Quantity::format($state))
                    ->alignEnd()
                    ->sortable()->visibleFrom('md'),
                TextColumn::make('reserved')
                    ->label(__('inventory.fields.reserved'))
                    ->formatStateUsing(fn ($state): string => Quantity::format($state))
                    ->alignEnd()
                    ->visibleFrom('lg'),
                TextColumn::make('available')
                    ->label(__('inventory.fields.available'))
                    ->formatStateUsing(fn ($state): string => Quantity::format($state))
                    ->weight('bold')
                    ->color(fn (StockLevel $record): ?string => (float) $record->available <= (float) $record->variant->reorder_point && (float) $record->variant->reorder_point > 0 ? 'danger' : null)
                    ->alignEnd()
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('warehouse_id')
                    ->label(__('inventory.fields.warehouse'))
                    ->relationship('warehouse', 'name'),
                Filter::make('in_stock')
                    ->label(__('inventory.filters.in_stock'))
                    ->default()
                    ->query(fn (Builder $query) => $query->where('on_hand', '!=', 0)),
                Filter::make('low_stock')
                    ->label(__('inventory.filters.low_stock'))
                    ->query(fn (Builder $query) => $query->whereHas('variant', fn (Builder $variant) => $variant
                        ->where('reorder_point', '>', 0)
                        ->whereColumn('reorder_point', '>=', 'stock_levels.available'))),
                Filter::make('expiring')
                    ->label(__('inventory.filters.expiring'))
                    ->query(fn (Builder $query) => $query->whereHas('batch', fn (Builder $batch) => Batch::whereExpiringWithin($batch, Tenant::company()->expiryAlertDays()))),
            ])
            ->recordActions([
                Action::make('history')
                    ->label(__('inventory.actions.history'))
                    ->icon(Heroicon::OutlinedClock)
                    ->iconButton()
                    ->url(fn (StockLevel $record): string => StockMovementResource::getUrl('index', [
                        'filters' => [
                            'product_variant_id' => ['value' => $record->product_variant_id],
                            'warehouse_id' => ['value' => $record->warehouse_id],
                        ],
                    ])),
            ])
            ->emptyStateHeading(__('inventory.stock_levels'))
            ->emptyStateIcon(Heroicon::OutlinedCube);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListStockLevels::route('/'),
        ];
    }
}

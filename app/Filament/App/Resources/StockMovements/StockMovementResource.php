<?php

namespace App\Filament\App\Resources\StockMovements;

use App\Enums\StockMovementType;
use App\Filament\App\Resources\StockMovements\Pages\ListStockMovements;
use App\Filament\App\Support\Inventory\StockItem;
use App\Models\StockMovement;
use App\Support\Inventory\Quantity;
use BackedEnum;
use Filament\Forms\Components\DatePicker;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * The stock ledger: every change, newest first. Read-only.
 */
class StockMovementResource extends Resource
{
    protected static ?string $model = StockMovement::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClock;

    protected static ?int $navigationSort = 50;

    protected static ?string $slug = 'stock-history';

    public static function getNavigationGroup(): ?string
    {
        return __('navigation.inventory');
    }

    public static function getModelLabel(): string
    {
        return __('inventory.movement');
    }

    public static function getPluralModelLabel(): string
    {
        return __('inventory.movements');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['variant.product', 'warehouse', 'batch', 'serialNumber', 'user', 'reference']))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('created_at')
                    ->label(__('inventory.fields.date'))
                    ->dateTime()
                    ->sortable(query: fn (Builder $query, string $direction) => $query->orderBy('id', $direction)),
                TextColumn::make('item')
                    ->label(__('inventory.fields.item'))
                    ->state(fn (StockMovement $record): string => $record->variant->displayName())
                    ->description(fn (StockMovement $record): string => collect([
                        $record->variant->sku,
                        $record->batch?->lot_number,
                        $record->serialNumber?->serial,
                    ])->filter()->implode(' · '))
                    ->wrap(),
                TextColumn::make('type')
                    ->label(__('inventory.fields.type'))
                    ->badge(),
                TextColumn::make('quantity')
                    ->label(__('inventory.fields.change'))
                    ->formatStateUsing(fn ($state): string => Quantity::signed($state))
                    ->color(fn ($state): string => (float) $state > 0 ? 'success' : 'danger')
                    ->alignEnd(),
                TextColumn::make('balance_after')
                    ->label(__('inventory.fields.balance'))
                    ->formatStateUsing(fn ($state): string => Quantity::format($state))
                    ->alignEnd()
                    ->visibleFrom('md'),
                TextColumn::make('warehouse.name')
                    ->label(__('inventory.fields.warehouse'))
                    ->visibleFrom('md'),
                TextColumn::make('unit_cost')
                    ->label(__('inventory.fields.unit_cost'))
                    ->numeric(decimalPlaces: 2)
                    ->alignEnd()
                    ->visibleFrom('lg'),
                TextColumn::make('document')
                    ->label(__('inventory.fields.reference'))
                    ->state(fn (StockMovement $record): ?string => $record->reference?->getAttribute('number'))
                    ->description(fn (StockMovement $record): ?string => $record->note)
                    ->placeholder(__('inventory.none'))
                    ->visibleFrom('lg'),
                TextColumn::make('user.name')
                    ->label(__('inventory.fields.user'))
                    ->placeholder(__('inventory.none'))
                    ->visibleFrom('xl'),
            ])
            ->filters([
                SelectFilter::make('product_variant_id')
                    ->label(__('inventory.fields.item'))
                    ->searchable()
                    ->getSearchResultsUsing(fn (string $search): array => StockItem::search($search))
                    ->getOptionLabelUsing(fn ($value): ?string => StockItem::label(StockItem::variant($value))),
                SelectFilter::make('warehouse_id')
                    ->label(__('inventory.fields.warehouse'))
                    ->relationship('warehouse', 'name'),
                SelectFilter::make('type')
                    ->label(__('inventory.fields.type'))
                    ->options(StockMovementType::class)
                    ->multiple(),
                Filter::make('date')
                    ->schema([
                        DatePicker::make('from')->label(__('inventory.fields.date').' ≥'),
                        DatePicker::make('until')->label(__('inventory.fields.date').' ≤'),
                    ])
                    ->query(fn (Builder $query, array $data) => $query
                        ->when($data['from'] ?? null, fn (Builder $query, string $date) => $query->whereDate('created_at', '>=', $date))
                        ->when($data['until'] ?? null, fn (Builder $query, string $date) => $query->whereDate('created_at', '<=', $date))),
            ])
            ->emptyStateIcon(Heroicon::OutlinedClock);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListStockMovements::route('/'),
        ];
    }
}

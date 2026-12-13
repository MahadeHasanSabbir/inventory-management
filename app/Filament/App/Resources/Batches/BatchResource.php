<?php

namespace App\Filament\App\Resources\Batches;

use App\Filament\App\Resources\Batches\Pages\ManageBatches;
use App\Filament\App\Support\Tenant;
use App\Models\Batch;
use App\Support\Inventory\Quantity;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Lots of batch-tracked items with their expiry dates. Created by receipts
 * and adjustments; only the dates can be corrected here.
 */
class BatchResource extends Resource
{
    protected static ?string $model = Batch::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static ?int $navigationSort = 60;

    public static function getNavigationGroup(): ?string
    {
        return __('navigation.inventory');
    }

    public static function getModelLabel(): string
    {
        return __('inventory.batch');
    }

    public static function getPluralModelLabel(): string
    {
        return __('inventory.batches');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(['default' => 1, 'md' => 2])
            ->components([
                TextInput::make('lot_number')
                    ->label(__('inventory.fields.lot_number'))
                    ->disabled()
                    ->columnSpanFull(),
                DatePicker::make('manufactured_on')->label(__('inventory.fields.manufactured_on')),
                DatePicker::make('expires_on')
                    ->label(__('inventory.fields.expires_on'))
                    ->afterOrEqual('manufactured_on'),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query
                ->with('variant.product')
                ->withSum('stockLevels as on_hand_total', 'on_hand'))
            ->defaultSort(fn (Builder $query) => $query->orderByRaw('expires_on IS NULL')->orderBy('expires_on'))
            ->columns([
                TextColumn::make('lot_number')
                    ->label(__('inventory.fields.lot_number'))
                    ->searchable()
                    ->weight('bold'),
                TextColumn::make('item')
                    ->label(__('inventory.fields.item'))
                    ->state(fn (Batch $record): string => $record->variant->displayName())
                    ->description(fn (Batch $record): string => $record->variant->sku)
                    ->wrap()->visibleFrom('md'),
                TextColumn::make('manufactured_on')
                    ->label(__('inventory.fields.manufactured_on'))
                    ->date()
                    ->visibleFrom('lg'),
                TextColumn::make('expires_on')
                    ->label(__('inventory.fields.expires_on'))
                    ->date()
                    ->badge()
                    ->color(fn (Batch $record): string => $record->expiryColor() ?? 'gray')
                    ->sortable(),
                TextColumn::make('on_hand_total')
                    ->label(__('inventory.fields.on_hand'))
                    ->formatStateUsing(fn ($state): string => Quantity::format($state ?? 0))
                    ->alignEnd()->visibleFrom('md'),
            ])
            ->filters([
                Filter::make('in_stock')
                    ->label(__('inventory.filters.in_stock'))
                    ->default()
                    ->query(fn (Builder $query) => $query->whereHas('stockLevels', fn (Builder $level) => $level->where('on_hand', '>', 0))),
                Filter::make('expiring')
                    ->label(__('inventory.filters.expiring'))
                    ->query(fn (Builder $query) => Batch::whereExpiringWithin($query, Tenant::company()->expiryAlertDays())),
                Filter::make('expired')
                    ->label(__('inventory.filters.expired'))
                    ->query(fn (Builder $query) => $query->whereDate('expires_on', '<', Batch::today()->toDateString())),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageBatches::route('/'),
        ];
    }
}

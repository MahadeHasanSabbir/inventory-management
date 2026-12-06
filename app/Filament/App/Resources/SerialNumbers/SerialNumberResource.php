<?php

namespace App\Filament\App\Resources\SerialNumbers;

use App\Enums\SerialStatus;
use App\Filament\App\Resources\SerialNumbers\Pages\ListSerialNumbers;
use App\Filament\App\Resources\SerialNumbers\Pages\ViewSerialNumber;
use App\Filament\App\Support\Inventory\StockItem;
use App\Models\SerialNumber;
use App\Models\StockMovement;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Look up any serial-numbered unit and its full history.
 */
class SerialNumberResource extends Resource
{
    protected static ?string $model = SerialNumber::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedFingerPrint;

    protected static ?int $navigationSort = 70;

    protected static ?string $recordTitleAttribute = 'serial';

    public static function getNavigationGroup(): ?string
    {
        return __('navigation.inventory');
    }

    public static function getModelLabel(): string
    {
        return __('inventory.serial_number');
    }

    public static function getPluralModelLabel(): string
    {
        return __('inventory.serial_numbers');
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->columns(['default' => 1, 'md' => 2])
            ->components([
                Section::make()
                    ->columns(['default' => 1, 'md' => 2])
                    ->columnSpanFull()
                    ->schema([
                        TextEntry::make('serial')->label(__('inventory.fields.serial'))->weight('bold')->copyable(),
                        TextEntry::make('status')->label(__('inventory.fields.status'))->badge(),
                        TextEntry::make('item')
                            ->label(__('inventory.fields.item'))
                            ->state(fn (SerialNumber $record): string => (string) StockItem::label($record->variant)),
                        TextEntry::make('warehouse.name')
                            ->label(__('inventory.fields.warehouse'))
                            ->placeholder(__('inventory.none')),
                    ]),
                RepeatableEntry::make('movements')
                    ->label(__('inventory.movements'))
                    ->columnSpanFull()
                    ->state(fn (SerialNumber $record) => $record->movements()->with(['warehouse', 'reference', 'user'])->orderBy('id')->get())
                    ->table([
                        TableColumn::make(__('inventory.fields.date')),
                        TableColumn::make(__('inventory.fields.type')),
                        TableColumn::make(__('inventory.fields.warehouse')),
                        TableColumn::make(__('inventory.fields.reference')),
                    ])
                    ->schema([
                        TextEntry::make('created_at')->dateTime(),
                        TextEntry::make('type')->badge(),
                        TextEntry::make('warehouse.name'),
                        TextEntry::make('reference')
                            ->state(fn (StockMovement $record): string => (string) ($record->reference?->getAttribute('number') ?? __('inventory.none'))),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['variant.product', 'warehouse']))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('serial')
                    ->label(__('inventory.fields.serial'))
                    ->searchable()
                    ->weight('bold'),
                TextColumn::make('item')
                    ->label(__('inventory.fields.item'))
                    ->state(fn (SerialNumber $record): string => $record->variant->displayName())
                    ->description(fn (SerialNumber $record): string => $record->variant->sku)
                    ->wrap()
                    ->visibleFrom('sm'),
                TextColumn::make('status')
                    ->label(__('inventory.fields.status'))
                    ->badge(),
                TextColumn::make('warehouse.name')
                    ->label(__('inventory.fields.warehouse'))
                    ->placeholder(__('inventory.none'))
                    ->visibleFrom('md'),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label(__('inventory.fields.status'))
                    ->options(SerialStatus::class),
                SelectFilter::make('warehouse_id')
                    ->label(__('inventory.fields.warehouse'))
                    ->relationship('warehouse', 'name'),
            ])
            ->recordActions([
                ViewAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSerialNumbers::route('/'),
            'view' => ViewSerialNumber::route('/{record}'),
        ];
    }
}

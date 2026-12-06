<?php

namespace App\Filament\App\Resources\StockTransfers;

use App\Enums\TrackingMode;
use App\Enums\TransferStatus;
use App\Filament\App\Resources\StockTransfers\Pages\CreateStockTransfer;
use App\Filament\App\Resources\StockTransfers\Pages\EditStockTransfer;
use App\Filament\App\Resources\StockTransfers\Pages\ListStockTransfers;
use App\Filament\App\Resources\StockTransfers\Pages\ViewStockTransfer;
use App\Filament\App\Support\Inventory\StockItem;
use App\Filament\App\Support\Inventory\WarehouseSelect;
use App\Models\StockTransfer;
use App\Models\StockTransferLine;
use App\Models\Warehouse;
use App\Support\Inventory\Quantity;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class StockTransferResource extends Resource
{
    protected static ?string $model = StockTransfer::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTruck;

    protected static ?int $navigationSort = 30;

    protected static ?string $recordTitleAttribute = 'number';

    public static function getNavigationGroup(): ?string
    {
        return __('navigation.inventory');
    }

    public static function getModelLabel(): string
    {
        return __('inventory.transfer');
    }

    public static function getPluralModelLabel(): string
    {
        return __('inventory.transfers');
    }

    public static function getNavigationBadge(): ?string
    {
        $inTransit = StockTransfer::query()->where('status', TransferStatus::InTransit)->count();

        return $inTransit > 0 ? (string) $inTransit : null;
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return __('inventory.help.in_transit');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make()
                    ->columns(['default' => 1, 'md' => 2])
                    ->schema([
                        WarehouseSelect::make('from_warehouse_id', __('inventory.fields.from_warehouse'))->live(),
                        WarehouseSelect::make('to_warehouse_id', __('inventory.fields.to_warehouse'), withDefault: false)
                            ->different('from_warehouse_id'),
                        Textarea::make('note')
                            ->label(__('inventory.fields.note'))
                            ->rows(2)
                            ->maxLength(1000)
                            ->columnSpanFull(),
                    ]),
                Repeater::make('lines')
                    ->label(__('inventory.fields.lines'))
                    ->relationship()
                    ->minItems(1)
                    ->defaultItems(1)
                    ->columns(['default' => 1, 'md' => 2, 'lg' => 4])
                    ->itemLabel(fn (array $state): ?string => StockItem::label(StockItem::variant($state['product_variant_id'] ?? null)))
                    ->schema([
                        StockItem::select()->columnSpan(['md' => 2]),
                        TextInput::make('quantity')
                            ->label(__('inventory.fields.quantity'))
                            ->required()
                            ->inputMode('decimal')
                            ->rule('numeric')
                            ->rule('gt:0')
                            ->rule('decimal:0,3'),
                        Select::make('batch_id')
                            ->label(__('inventory.fields.batch'))
                            ->placeholder(__('inventory.help.fefo'))
                            ->options(fn (Get $get): array => StockItem::batchOptions(
                                $get('product_variant_id'),
                                Warehouse::query()->find($get('../../from_warehouse_id')),
                            ))
                            ->visible(StockItem::tracks(TrackingMode::Batch)),
                        TagsInput::make('serials')
                            ->label(__('inventory.fields.serials'))
                            ->helperText(__('inventory.help.serials'))
                            ->splitKeys(['Tab', ','])
                            ->reorderable(false)
                            ->columnSpanFull()
                            ->visible(StockItem::tracks(TrackingMode::Serial)),
                    ]),
            ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make()
                    ->columns(['default' => 1, 'sm' => 2, 'lg' => 4])
                    ->schema([
                        TextEntry::make('number')->label(__('inventory.fields.number'))->weight('bold'),
                        TextEntry::make('status')->label(__('inventory.fields.status'))->badge(),
                        TextEntry::make('fromWarehouse.name')->label(__('inventory.fields.from_warehouse')),
                        TextEntry::make('toWarehouse.name')->label(__('inventory.fields.to_warehouse')),
                        TextEntry::make('dispatched_at')->label(__('inventory.fields.dispatched_at'))->dateTime()->placeholder(__('inventory.none')),
                        TextEntry::make('received_at')->label(__('inventory.fields.received_at'))->dateTime()->placeholder(__('inventory.none')),
                        TextEntry::make('note')->label(__('inventory.fields.note'))->placeholder(__('inventory.none'))->columnSpanFull(),
                    ]),
                RepeatableEntry::make('lines')
                    ->label(__('inventory.fields.lines'))
                    ->table([
                        TableColumn::make(__('inventory.fields.item')),
                        TableColumn::make(__('inventory.fields.batch')),
                        TableColumn::make(__('inventory.fields.quantity'))->alignEnd(),
                        TableColumn::make(__('inventory.fields.received'))->alignEnd(),
                        TableColumn::make(__('inventory.fields.serials')),
                    ])
                    ->schema([
                        TextEntry::make('item')->state(fn (StockTransferLine $record): string => (string) StockItem::label($record->variant)),
                        TextEntry::make('lot')->state(fn (StockTransferLine $record): string => $record->batch->lot_number ?? __('inventory.none')),
                        TextEntry::make('quantity')->formatStateUsing(fn ($state): string => Quantity::format($state))->alignEnd(),
                        TextEntry::make('received_quantity')
                            ->formatStateUsing(fn ($state): string => Quantity::format($state))
                            ->color(fn (StockTransferLine $record): ?string => $record->received_quantity !== null && (float) $record->received_quantity < (float) $record->quantity ? 'danger' : null)
                            ->placeholder(__('inventory.none'))
                            ->alignEnd(),
                        TextEntry::make('serials')->state(fn (StockTransferLine $record): string => implode(', ', $record->serials ?? []) ?: __('inventory.none')),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['fromWarehouse', 'toWarehouse'])->withCount('lines'))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('number')
                    ->label(__('inventory.fields.number'))
                    ->searchable()
                    ->weight('bold')
                    ->description(fn (StockTransfer $record): string => "{$record->fromWarehouse->name} → {$record->toWarehouse->name}"),
                TextColumn::make('status')->label(__('inventory.fields.status'))->badge(),
                TextColumn::make('lines_count')->label(__('inventory.fields.lines'))->alignEnd()->visibleFrom('sm'),
                TextColumn::make('dispatched_at')->label(__('inventory.fields.dispatched_at'))->dateTime()->placeholder(__('inventory.none'))->visibleFrom('md'),
                TextColumn::make('received_at')->label(__('inventory.fields.received_at'))->dateTime()->placeholder(__('inventory.none'))->visibleFrom('lg'),
            ])
            ->filters([
                SelectFilter::make('status')->label(__('inventory.fields.status'))->options(TransferStatus::class),
                SelectFilter::make('from_warehouse_id')->label(__('inventory.fields.from_warehouse'))->relationship('fromWarehouse', 'name'),
                SelectFilter::make('to_warehouse_id')->label(__('inventory.fields.to_warehouse'))->relationship('toWarehouse', 'name'),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListStockTransfers::route('/'),
            'create' => CreateStockTransfer::route('/create'),
            'view' => ViewStockTransfer::route('/{record}'),
            'edit' => EditStockTransfer::route('/{record}/edit'),
        ];
    }
}

<?php

namespace App\Filament\App\Resources\GoodsReceipts;

use App\Filament\App\Resources\GoodsReceipts\Pages\ListGoodsReceipts;
use App\Filament\App\Resources\GoodsReceipts\Pages\ViewGoodsReceipt;
use App\Filament\App\Resources\PurchaseOrders\PurchaseOrderResource;
use App\Filament\App\Support\Inventory\StockItem;
use App\Filament\App\Support\Tenant;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptItem;
use App\Support\Inventory\Quantity;
use App\Support\Money\MoneyFormatter;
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
 * Deliveries received against purchase orders. Read-only: a receipt is the
 * record behind its stock movements.
 */
class GoodsReceiptResource extends Resource
{
    protected static ?string $model = GoodsReceipt::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedInboxArrowDown;

    protected static ?int $navigationSort = 15;

    protected static ?string $recordTitleAttribute = 'number';

    public static function getNavigationGroup(): ?string
    {
        return __('navigation.purchasing');
    }

    public static function getModelLabel(): string
    {
        return __('purchasing.receipt');
    }

    public static function getPluralModelLabel(): string
    {
        return __('purchasing.receipts');
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make()
                    ->columns(['default' => 1, 'sm' => 2, 'lg' => 4])
                    ->schema([
                        TextEntry::make('number')->label(__('purchasing.fields.number'))->weight('bold'),
                        TextEntry::make('purchaseOrder.number')
                            ->label(__('purchasing.order'))
                            ->url(fn (GoodsReceipt $record): ?string => PurchaseOrderResource::canView($record->purchaseOrder)
                                ? PurchaseOrderResource::getUrl('view', ['record' => $record->purchaseOrder])
                                : null)
                            ->color('primary'),
                        TextEntry::make('purchaseOrder.supplier.name')->label(__('purchasing.supplier')),
                        TextEntry::make('warehouse.name')->label(__('purchasing.fields.warehouse')),
                        TextEntry::make('received_on')->label(__('purchasing.fields.received_on'))->date(),
                        TextEntry::make('supplier_reference')->label(__('purchasing.fields.delivery_reference'))->placeholder(__('purchasing.none')),
                        TextEntry::make('creator.name')->label(__('purchasing.fields.received_by'))->placeholder(__('purchasing.none')),
                        TextEntry::make('note')->label(__('purchasing.fields.note'))->placeholder(__('purchasing.none'))->columnSpanFull(),
                    ]),
                RepeatableEntry::make('items')
                    ->label(__('purchasing.fields.items'))
                    ->table([
                        TableColumn::make(__('purchasing.fields.item')),
                        TableColumn::make(__('inventory.fields.batch')),
                        TableColumn::make(__('purchasing.fields.quantity'))->alignEnd(),
                        TableColumn::make(__('purchasing.fields.landed_cost', ['currency' => Tenant::baseCurrency()]))->alignEnd(),
                        TableColumn::make(__('inventory.fields.serials')),
                    ])
                    ->schema([
                        TextEntry::make('item')->state(fn (GoodsReceiptItem $record): string => (string) StockItem::label($record->variant)),
                        TextEntry::make('lot')->state(fn (GoodsReceiptItem $record): string => $record->batch?->label() ?? __('purchasing.none')),
                        TextEntry::make('quantity')->formatStateUsing(fn ($state): string => Quantity::format($state))->alignEnd(),
                        TextEntry::make('unit_cost')->formatStateUsing(fn (string $state): string => MoneyFormatter::unitAmount($state, Tenant::baseCurrency()))->alignEnd(),
                        TextEntry::make('serials')->state(fn (GoodsReceiptItem $record): string => implode(', ', $record->serials ?? []) ?: __('purchasing.none')),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['purchaseOrder.supplier', 'warehouse'])->withCount('items'))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('number')
                    ->label(__('purchasing.fields.number'))
                    ->searchable()
                    ->weight('bold')
                    ->description(fn (GoodsReceipt $record): string => $record->purchaseOrder->number.' · '.$record->purchaseOrder->supplier->name),
                TextColumn::make('received_on')->label(__('purchasing.fields.received_on'))->date()->sortable(),
                TextColumn::make('warehouse.name')->label(__('purchasing.fields.warehouse'))->visibleFrom('md'),
                TextColumn::make('items_count')->label(__('purchasing.fields.items'))->alignEnd()->visibleFrom('sm'),
                TextColumn::make('supplier_reference')->label(__('purchasing.fields.delivery_reference'))->placeholder(__('purchasing.none'))->searchable()->visibleFrom('lg'),
            ])
            ->filters([
                SelectFilter::make('warehouse_id')->label(__('purchasing.fields.warehouse'))->relationship('warehouse', 'name'),
            ])
            ->recordActions([
                ViewAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListGoodsReceipts::route('/'),
            'view' => ViewGoodsReceipt::route('/{record}'),
        ];
    }
}

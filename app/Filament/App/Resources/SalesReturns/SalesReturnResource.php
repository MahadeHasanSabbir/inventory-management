<?php

namespace App\Filament\App\Resources\SalesReturns;

use App\Filament\App\Resources\SalesOrders\SalesOrderResource;
use App\Filament\App\Resources\SalesReturns\Pages\ListSalesReturns;
use App\Filament\App\Resources\SalesReturns\Pages\ViewSalesReturn;
use App\Filament\App\Support\Inventory\StockItem;
use App\Models\SalesReturn;
use App\Models\SalesReturnItem;
use App\Support\Inventory\Quantity;
use App\Support\Money\MoneyFormatter;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Goods customers sent back. Read-only: a return is the record behind its
 * stock movements and the customer's credit.
 */
class SalesReturnResource extends Resource
{
    protected static ?string $model = SalesReturn::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowUturnLeft;

    protected static ?int $navigationSort = 20;

    protected static ?string $recordTitleAttribute = 'number';

    public static function getNavigationGroup(): ?string
    {
        return __('navigation.sales');
    }

    public static function getModelLabel(): string
    {
        return __('sales.return');
    }

    public static function getPluralModelLabel(): string
    {
        return __('sales.returns');
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make()
                    ->columns(['default' => 1, 'sm' => 2, 'lg' => 4])
                    ->schema([
                        TextEntry::make('number')->label(__('sales.fields.number'))->weight('bold'),
                        TextEntry::make('salesOrder.number')
                            ->label(__('sales.order'))
                            ->url(fn (SalesReturn $record): ?string => SalesOrderResource::canView($record->salesOrder)
                                ? SalesOrderResource::getUrl('view', ['record' => $record->salesOrder])
                                : null)
                            ->color('primary'),
                        TextEntry::make('salesOrder.customer.name')->label(__('sales.customer'))->placeholder(__('sales.walk_in')),
                        TextEntry::make('warehouse.name')->label(__('sales.fields.return_into')),
                        TextEntry::make('returned_on')->label(__('sales.fields.returned_on'))->date(),
                        TextEntry::make('credit_total')
                            ->label(__('sales.fields.credit'))
                            ->state(fn (SalesReturn $record): string => MoneyFormatter::format($record->credit_total))
                            ->weight('bold'),
                        TextEntry::make('creator.name')->label(__('inventory.fields.user'))->placeholder(__('sales.none')),
                        TextEntry::make('note')->label(__('sales.fields.note'))->placeholder(__('sales.none'))->columnSpanFull(),
                    ]),
                RepeatableEntry::make('items')
                    ->label(__('sales.fields.items'))
                    ->table([
                        TableColumn::make(__('sales.fields.item')),
                        TableColumn::make(__('sales.fields.quantity'))->alignEnd(),
                        TableColumn::make(__('sales.fields.restock')),
                        TableColumn::make(__('sales.fields.serials')),
                        TableColumn::make(__('sales.fields.credit'))->alignEnd(),
                    ])
                    ->schema([
                        TextEntry::make('item')
                            ->state(fn (SalesReturnItem $record): string => (string) StockItem::label($record->variant))
                            ->belowContent(fn (SalesReturnItem $record): ?string => $record->batch?->label()),
                        TextEntry::make('quantity')->formatStateUsing(fn ($state): string => Quantity::format($state))->alignEnd(),
                        IconEntry::make('restock')->boolean(),
                        TextEntry::make('serials')->state(fn (SalesReturnItem $record): string => implode(', ', $record->serials ?? []) ?: __('sales.none')),
                        TextEntry::make('credit')
                            ->state(fn (SalesReturnItem $record): string => MoneyFormatter::format($record->creditAmount()))
                            ->alignEnd(),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['salesOrder.customer', 'warehouse']))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('number')
                    ->label(__('sales.fields.number'))
                    ->searchable()
                    ->weight('bold')
                    ->description(fn (SalesReturn $record): string => $record->salesOrder->number.' · '.($record->salesOrder->customer->name ?? __('sales.walk_in'))),
                TextColumn::make('returned_on')->label(__('sales.fields.returned_on'))->date()->sortable(),
                TextColumn::make('warehouse.name')->label(__('sales.fields.return_into'))->visibleFrom('md'),
                TextColumn::make('credit_total')
                    ->label(__('sales.fields.credit'))
                    ->state(fn (SalesReturn $record): string => MoneyFormatter::format($record->credit_total))
                    ->alignEnd(),
            ])
            ->recordActions([
                ViewAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSalesReturns::route('/'),
            'view' => ViewSalesReturn::route('/{record}'),
        ];
    }
}

<?php

namespace App\Filament\App\Resources\PurchaseOrders;

use App\Enums\PurchaseOrderStatus;
use App\Filament\App\Resources\GoodsReceipts\GoodsReceiptResource;
use App\Filament\App\Resources\PurchaseOrders\Pages\CreatePurchaseOrder;
use App\Filament\App\Resources\PurchaseOrders\Pages\EditPurchaseOrder;
use App\Filament\App\Resources\PurchaseOrders\Pages\ListPurchaseOrders;
use App\Filament\App\Resources\PurchaseOrders\Pages\ReceiveGoods;
use App\Filament\App\Resources\PurchaseOrders\Pages\ViewPurchaseOrder;
use App\Filament\App\Support\Inventory\StockItem;
use App\Filament\App\Support\Inventory\WarehouseSelect;
use App\Filament\App\Support\Tenant;
use App\Models\GoodsReceipt;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\Supplier;
use App\Models\TaxRate;
use App\Support\Decimal;
use App\Support\Inventory\Quantity;
use App\Support\Localization\Regions;
use App\Support\Money\CurrencyConverter;
use App\Support\Money\MissingExchangeRate;
use App\Support\Money\MoneyFormatter;
use BackedEnum;
use Carbon\CarbonImmutable;
use Closure;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class PurchaseOrderResource extends Resource
{
    protected static ?string $model = PurchaseOrder::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShoppingCart;

    protected static ?int $navigationSort = 10;

    protected static ?string $recordTitleAttribute = 'number';

    public static function getNavigationGroup(): ?string
    {
        return __('navigation.purchasing');
    }

    public static function getModelLabel(): string
    {
        return __('purchasing.order');
    }

    public static function getPluralModelLabel(): string
    {
        return __('purchasing.orders');
    }

    public static function getNavigationBadge(): ?string
    {
        $open = PurchaseOrder::query()->whereIn('status', PurchaseOrderStatus::open())->count();

        return $open > 0 ? (string) $open : null;
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return __('purchasing.help.open_badge');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make()
                    ->columns(['default' => 1, 'md' => 2, 'lg' => 3])
                    ->schema([
                        Select::make('supplier_id')
                            ->label(__('purchasing.supplier'))
                            ->options(fn (?PurchaseOrder $record): array => Supplier::query()
                                ->where(fn (Builder $query) => $query->where('is_active', true)->orWhere('id', $record?->supplier_id))
                                ->orderBy('name')
                                ->get()
                                ->mapWithKeys(fn (Supplier $supplier): array => [$supplier->id => $supplier->label()])
                                ->all())
                            ->searchable()
                            ->required()
                            ->live()
                            ->afterStateUpdated(function (Set $set, Get $get, mixed $state): void {
                                $supplier = filled($state) ? Supplier::query()->find($state) : null;

                                if ($supplier === null) {
                                    return;
                                }

                                $set('currency', $supplier->currency);
                                $set('exchange_rate', self::rateFor($supplier->currency, $get('ordered_on')));

                                if ($supplier->lead_time_days !== null && filled($get('ordered_on'))) {
                                    $set('expected_on', CarbonImmutable::parse($get('ordered_on'))->addDays($supplier->lead_time_days)->toDateString());
                                }
                            }),
                        WarehouseSelect::make('warehouse_id', __('purchasing.fields.deliver_to')),
                        Select::make('currency')
                            ->label(__('purchasing.fields.currency'))
                            ->options(fn (): array => Regions::currencies())
                            ->in(fn (): array => array_keys(Regions::currencies()))
                            ->default(fn (): string => Tenant::baseCurrency())
                            ->searchable()
                            ->required()
                            ->live()
                            ->afterStateUpdated(fn (Set $set, Get $get, mixed $state) => $set('exchange_rate', self::rateFor((string) $state, $get('ordered_on')))),
                        TextInput::make('exchange_rate')
                            ->label(__('purchasing.fields.exchange_rate'))
                            ->helperText(fn (Get $get): string => __('purchasing.help.exchange_rate', [
                                'currency' => $get('currency') ?: '…',
                                'base' => Tenant::baseCurrency(),
                            ]))
                            ->visible(fn (Get $get): bool => filled($get('currency')) && $get('currency') !== Tenant::baseCurrency())
                            ->required()
                            ->inputMode('decimal')
                            ->rule('numeric')
                            ->rule('gt:0')
                            ->maxValue(9_999_999_999)
                            ->rule('decimal:0,10')
                            ->suffix(fn (): string => Tenant::baseCurrency()),
                        DatePicker::make('ordered_on')
                            ->label(__('purchasing.fields.ordered_on'))
                            ->required()
                            ->native(false)
                            ->default(fn (): string => Tenant::today()),
                        DatePicker::make('expected_on')
                            ->label(__('purchasing.fields.expected_on'))
                            ->native(false)
                            ->afterOrEqual('ordered_on'),
                        TextInput::make('supplier_reference')
                            ->label(__('purchasing.fields.supplier_reference'))
                            ->helperText(__('purchasing.help.supplier_reference'))
                            ->maxLength(60),
                        Textarea::make('note')
                            ->label(__('purchasing.fields.note'))
                            ->rows(2)
                            ->maxLength(2000)
                            ->columnSpanFull(),
                    ]),
                Repeater::make('items')
                    ->label(__('purchasing.fields.items'))
                    ->relationship()
                    ->minItems(1)
                    ->defaultItems(1)
                    ->columns(['default' => 1, 'md' => 2, 'lg' => 5])
                    ->itemLabel(fn (array $state): ?string => StockItem::label(StockItem::variant($state['product_variant_id'] ?? null)))
                    ->schema([
                        StockItem::select()
                            ->distinct()
                            ->columnSpan(['md' => 2])
                            ->afterStateUpdated(function (Set $set, Get $get, mixed $state): void {
                                $variant = StockItem::variant($state);

                                if ($variant === null) {
                                    return;
                                }

                                // The list cost, when ordering in the base currency.
                                if ($get('../../currency') === Tenant::baseCurrency() && blank($get('unit_cost'))) {
                                    $set('unit_cost', (string) $variant->cost->getAmount());
                                }

                                $set('tax_rate', Decimal::trim($variant->product->taxRate->rate ?? '0'));
                            }),
                        TextInput::make('quantity')
                            ->label(__('purchasing.fields.quantity'))
                            ->required()
                            ->inputMode('decimal')
                            ->rule('numeric')
                            ->rule('gt:0')
                            ->maxValue(99_999_999_999)
                            ->rule('decimal:0,3')
                            ->rule(fn (Get $get): Closure => self::wholeUnitsRule($get('product_variant_id'))),
                        TextInput::make('unit_cost')
                            ->label(__('purchasing.fields.unit_cost'))
                            ->required()
                            ->prefix(fn (Get $get): ?string => $get('../../currency'))
                            ->inputMode('decimal')
                            ->rule('numeric')
                            ->minValue(0)
                            ->maxValue(9_999_999_999)
                            ->rule('decimal:0,6'),
                        TextInput::make('tax_rate')
                            ->label(__('purchasing.fields.tax_rate'))
                            ->suffix('%')
                            ->default('0')
                            ->required()
                            ->inputMode('decimal')
                            ->rule('numeric')
                            ->minValue(0)
                            ->maxValue(100)
                            ->rule('decimal:0,4'),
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
                        TextEntry::make('number')->label(__('purchasing.fields.number'))->weight('bold'),
                        TextEntry::make('status')->label(__('purchasing.fields.status'))->badge(),
                        TextEntry::make('supplier.name')->label(__('purchasing.supplier')),
                        TextEntry::make('warehouse.name')->label(__('purchasing.fields.deliver_to')),
                        TextEntry::make('ordered_on')->label(__('purchasing.fields.ordered_on'))->date(),
                        TextEntry::make('expected_on')
                            ->label(__('purchasing.fields.expected_on'))
                            ->date()
                            ->color(fn (PurchaseOrder $record): ?string => self::isOverdue($record) ? 'danger' : null)
                            ->placeholder(__('purchasing.none')),
                        TextEntry::make('exchange_rate')
                            ->label(__('purchasing.fields.exchange_rate'))
                            ->state(fn (PurchaseOrder $record): string => MoneyFormatter::rateLabel($record->currency, $record->exchange_rate, Tenant::baseCurrency()))
                            ->visible(fn (PurchaseOrder $record): bool => $record->isForeignCurrency()),
                        TextEntry::make('supplier_reference')->label(__('purchasing.fields.supplier_reference'))->placeholder(__('purchasing.none')),
                        TextEntry::make('ordered_at')
                            ->label(__('purchasing.fields.ordered_at'))
                            ->dateTime()
                            ->placeholder(__('purchasing.none')),
                        TextEntry::make('note')->label(__('purchasing.fields.note'))->placeholder(__('purchasing.none'))->columnSpanFull(),
                    ]),
                RepeatableEntry::make('items')
                    ->label(__('purchasing.fields.items'))
                    ->table([
                        TableColumn::make(__('purchasing.fields.item')),
                        TableColumn::make(__('purchasing.fields.quantity'))->alignEnd(),
                        TableColumn::make(__('purchasing.fields.received'))->alignEnd(),
                        TableColumn::make(__('purchasing.fields.unit_cost'))->alignEnd(),
                        TableColumn::make(__('purchasing.fields.tax_rate'))->alignEnd(),
                        TableColumn::make(__('purchasing.fields.line_total'))->alignEnd(),
                    ])
                    ->schema([
                        TextEntry::make('item')->state(fn (PurchaseOrderItem $record): string => (string) StockItem::label($record->variant)),
                        TextEntry::make('quantity')->formatStateUsing(fn ($state): string => Quantity::format($state))->alignEnd(),
                        TextEntry::make('received_quantity')
                            ->formatStateUsing(fn ($state): string => Quantity::format($state))
                            ->color(fn (PurchaseOrderItem $record): string => $record->outstanding()->isZero() ? 'success' : 'warning')
                            ->alignEnd(),
                        TextEntry::make('unit_cost')
                            ->state(fn (PurchaseOrderItem $record): string => MoneyFormatter::unitAmount($record->unit_cost, $record->order->currency))
                            ->alignEnd(),
                        TextEntry::make('tax_rate')->formatStateUsing(fn (string $state): string => TaxRate::formatRate($state))->alignEnd(),
                        TextEntry::make('line_total')
                            ->state(fn (PurchaseOrderItem $record): string => MoneyFormatter::format($record->lineTotal()))
                            ->alignEnd(),
                    ]),
                Grid::make(['default' => 1, 'md' => 2])
                    ->schema([
                        RepeatableEntry::make('receipts')
                            ->label(__('purchasing.receipts'))
                            ->placeholder(__('purchasing.help.no_receipts'))
                            ->table([
                                TableColumn::make(__('purchasing.fields.number')),
                                TableColumn::make(__('purchasing.fields.received_on')),
                                TableColumn::make(__('purchasing.fields.warehouse')),
                            ])
                            ->schema([
                                TextEntry::make('number')
                                    ->url(fn (GoodsReceipt $record): string => GoodsReceiptResource::getUrl('view', ['record' => $record]))
                                    ->color('primary'),
                                TextEntry::make('received_on')->date(),
                                TextEntry::make('warehouse.name'),
                            ]),
                        Section::make()
                            ->schema([
                                self::moneyEntry('subtotal', __('purchasing.fields.subtotal')),
                                self::moneyEntry('tax_total', __('purchasing.fields.tax')),
                                self::moneyEntry('total', __('purchasing.fields.total'))->weight('bold'),
                                self::moneyEntry('base_total', fn (): string => __('purchasing.fields.base_total', ['currency' => Tenant::baseCurrency()]))
                                    ->visible(fn (PurchaseOrder $record): bool => $record->isForeignCurrency())
                                    ->color('gray'),
                            ]),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('supplier'))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('number')
                    ->label(__('purchasing.fields.number'))
                    ->searchable()
                    ->weight('bold')
                    ->description(fn (PurchaseOrder $record): string => $record->supplier->name),
                TextColumn::make('status')->label(__('purchasing.fields.status'))->badge(),
                TextColumn::make('total')
                    ->label(__('purchasing.fields.total'))
                    ->state(fn (PurchaseOrder $record): string => MoneyFormatter::format($record->total))
                    ->alignEnd(),
                TextColumn::make('ordered_on')->label(__('purchasing.fields.ordered_on'))->date()->sortable()->visibleFrom('md'),
                TextColumn::make('expected_on')
                    ->label(__('purchasing.fields.expected_on'))
                    ->date()
                    ->sortable()
                    ->color(fn (PurchaseOrder $record): ?string => self::isOverdue($record) ? 'danger' : null)
                    ->placeholder(__('purchasing.none'))
                    ->visibleFrom('lg'),
            ])
            ->filters([
                SelectFilter::make('status')->label(__('purchasing.fields.status'))->options(PurchaseOrderStatus::class)->multiple(),
                SelectFilter::make('supplier_id')->label(__('purchasing.supplier'))->relationship('supplier', 'name')->searchable()->preload(),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPurchaseOrders::route('/'),
            'create' => CreatePurchaseOrder::route('/create'),
            'view' => ViewPurchaseOrder::route('/{record}'),
            'edit' => EditPurchaseOrder::route('/{record}/edit'),
            'receive' => ReceiveGoods::route('/{record}/receive'),
        ];
    }

    /**
     * Today's rate for the currency (as of the order date), or empty when none is recorded.
     */
    public static function rateFor(?string $currency, mixed $date): ?string
    {
        if (blank($currency) || $currency === Tenant::baseCurrency()) {
            return '1';
        }

        try {
            $rate = app(CurrencyConverter::class)->rate($currency, filled($date) ? CarbonImmutable::parse((string) $date) : null);
        } catch (MissingExchangeRate) {
            return null;
        }

        return Decimal::trim((string) $rate);
    }

    public static function isOverdue(PurchaseOrder $order): bool
    {
        return $order->status->isOpen()
            && $order->expected_on !== null
            && $order->expected_on->toDateString() < Tenant::today();
    }

    /**
     * An order amount, label left and figure right.
     */
    private static function moneyEntry(string $attribute, string|Closure $label): TextEntry
    {
        return TextEntry::make($attribute)
            ->label($label)
            ->state(fn (PurchaseOrder $record): string => MoneyFormatter::format($record->getAttribute($attribute)))
            ->alignEnd()
            ->inlineLabel();
    }

    /**
     * Fractions only for items that allow them (as receiving will require).
     */
    private static function wholeUnitsRule(mixed $variantId): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($variantId): void {
            $variant = StockItem::variant($variantId);

            if ($variant === null || ! is_numeric($value) || floor((float) $value) === (float) $value) {
                return;
            }

            if (! $variant->allowsFractions()) {
                $fail(__('inventory.errors.whole_units', ['item' => $variant->displayName()]));
            }
        };
    }
}

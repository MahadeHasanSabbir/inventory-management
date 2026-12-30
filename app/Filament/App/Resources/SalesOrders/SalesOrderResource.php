<?php

namespace App\Filament\App\Resources\SalesOrders;

use App\Enums\DeliveryStatus;
use App\Enums\PaymentKind;
use App\Enums\PaymentStatus;
use App\Enums\SalesChannel;
use App\Enums\SalesOrderStatus;
use App\Enums\TrackingMode;
use App\Filament\App\Resources\SalesOrders\Pages\CreateSalesOrder;
use App\Filament\App\Resources\SalesOrders\Pages\EditSalesOrder;
use App\Filament\App\Resources\SalesOrders\Pages\ListSalesOrders;
use App\Filament\App\Resources\SalesOrders\Pages\ReturnGoods;
use App\Filament\App\Resources\SalesOrders\Pages\ViewSalesOrder;
use App\Filament\App\Resources\SalesOrders\Schemas\OnlineOrder;
use App\Filament\App\Resources\SalesReturns\SalesReturnResource;
use App\Filament\App\Support\CustomerSelect;
use App\Filament\App\Support\DocumentCurrency;
use App\Filament\App\Support\Inventory\StockItem;
use App\Filament\App\Support\Inventory\WarehouseSelect;
use App\Filament\App\Support\LineItemTable;
use App\Filament\App\Support\Tenant;
use App\Http\Controllers\InvoicePdfController;
use App\Models\Customer;
use App\Models\SalesOrder;
use App\Models\SalesOrderDelivery;
use App\Models\SalesOrderItem;
use App\Models\SalesPayment;
use App\Models\SalesReturn;
use App\Models\Storefront;
use App\Models\TaxRate;
use App\Support\Decimal;
use App\Support\Inventory\Quantity;
use App\Support\Money\MoneyFormatter;
use App\Support\Shop\BdPhone;
use BackedEnum;
use Brick\Money\Money;
use Closure;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\RepeatableEntry;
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

class SalesOrderResource extends Resource
{
    protected static ?string $model = SalesOrder::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShoppingBag;

    protected static ?int $navigationSort = 10;

    protected static ?string $recordTitleAttribute = 'number';

    public static function getNavigationGroup(): ?string
    {
        return __('navigation.sales');
    }

    public static function getModelLabel(): string
    {
        return __('sales.order');
    }

    public static function getPluralModelLabel(): string
    {
        return __('sales.orders');
    }

    public static function getNavigationBadge(): ?string
    {
        $waiting = SalesOrder::query()
            ->where('status', SalesOrderStatus::Confirmed)
            // Not yet to be shipped: waiting for an online payment.
            ->whereDoesntHave('delivery', fn (Builder $query) => SalesOrderDelivery::whereAwaitingPayment($query))
            ->count();

        return $waiting > 0 ? (string) $waiting : null;
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return __('sales.help.open_badge');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make()
                    ->columns(['default' => 1, 'md' => 2, 'lg' => 3])
                    ->schema([
                        CustomerSelect::make()
                            ->live()
                            ->afterStateUpdated(function (Set $set, Get $get, mixed $state): void {
                                $customer = filled($state) ? Customer::query()->find($state) : null;

                                if ($customer !== null) {
                                    $set('currency', $customer->currency);
                                    $set('exchange_rate', DocumentCurrency::rateFor($customer->currency, $get('ordered_on')));
                                }
                            }),
                        WarehouseSelect::make('warehouse_id', __('sales.fields.ship_from'))->live(),
                        ...DocumentCurrency::fields('sales.help.exchange_rate'),
                        DatePicker::make('ordered_on')
                            ->label(__('sales.fields.ordered_on'))
                            ->required()
                            ->native(false)
                            ->default(fn (): string => Tenant::today()),
                        TextInput::make('customer_reference')
                            ->label(__('sales.fields.customer_reference'))
                            ->helperText(__('sales.help.customer_reference'))
                            ->maxLength(60),
                        Textarea::make('note')
                            ->label(__('sales.fields.note'))
                            ->rows(2)
                            ->maxLength(2000)
                            ->columnSpanFull(),
                    ]),
                Repeater::make('items')
                    ->label(__('sales.fields.items'))
                    ->relationship()
                    ->minItems(1)
                    ->defaultItems(1)
                    ->columns(['default' => 1, 'md' => 2, 'lg' => 6])
                    ->itemLabel(fn (array $state): ?string => StockItem::label(StockItem::variant($state['product_variant_id'] ?? null)))
                    ->schema([
                        StockItem::select(forSale: true)
                            ->distinct()
                            ->columnSpan(['md' => 2])
                            ->afterStateUpdated(function (Set $set, Get $get, mixed $state): void {
                                $set('batch_id', null);
                                $variant = StockItem::variant($state);

                                if ($variant === null) {
                                    return;
                                }

                                $set('unit_price', DocumentCurrency::fromBase($variant->price, $get('../../currency'), $get('../../exchange_rate')));
                                $set('tax_rate', Decimal::trim($variant->product->taxRate->rate ?? '0'));
                            }),
                        TextInput::make('quantity')
                            ->label(__('sales.fields.quantity'))
                            ->required()
                            ->inputMode('decimal')
                            ->rule('numeric')
                            ->rule('gt:0')
                            ->maxValue(99_999_999_999)
                            ->rule('decimal:0,3')
                            ->rule(fn (Get $get): Closure => StockItem::wholeUnitsRule($get('product_variant_id'))),
                        TextInput::make('unit_price')
                            ->label(__('sales.fields.unit_price'))
                            ->required()
                            ->prefix(fn (Get $get): ?string => $get('../../currency'))
                            ->inputMode('decimal')
                            ->rule('numeric')
                            ->minValue(0)
                            ->maxValue(9_999_999_999)
                            ->rule('decimal:0,6'),
                        self::percentInput('discount_rate', __('sales.fields.discount')),
                        self::percentInput('tax_rate', __('sales.fields.tax_rate')),
                        Select::make('batch_id')
                            ->label(__('sales.fields.lot'))
                            ->helperText(__('sales.help.lot'))
                            ->placeholder(__('sales.none'))
                            ->options(fn (Get $get): array => StockItem::batchOptions(
                                $get('product_variant_id'),
                                $get('../../warehouse_id'),
                            ))
                            ->visible(StockItem::tracks(TrackingMode::Batch))
                            ->native(false)
                            ->columnSpan(['md' => 2]),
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
                        TextEntry::make('number')->label(__('sales.fields.number'))->weight('bold'),
                        TextEntry::make('status')->label(__('sales.fields.status'))->badge(),
                        TextEntry::make('payment_status')
                            ->label(__('sales.fields.payment_status'))
                            ->badge()
                            ->visible(fn (SalesOrder $record): bool => ! $record->isDraft()),
                        TextEntry::make('customer.name')->label(__('sales.customer'))->placeholder(fn (SalesOrder $record): string => $record->customerName()),
                        TextEntry::make('warehouse.name')->label(__('sales.fields.ship_from')),
                        TextEntry::make('ordered_on')->label(__('sales.fields.ordered_on'))->date(),
                        TextEntry::make('exchange_rate')
                            ->label(__('sales.fields.exchange_rate'))
                            ->state(fn (SalesOrder $record): string => MoneyFormatter::rateLabel($record->currency, $record->exchange_rate, Tenant::baseCurrency()))
                            ->visible(fn (SalesOrder $record): bool => $record->isForeignCurrency()),
                        TextEntry::make('customer_reference')->label(__('sales.fields.customer_reference'))->placeholder(__('sales.none')),
                        TextEntry::make('invoice.number')
                            ->label(__('sales.fields.invoice_number'))
                            ->url(fn (SalesOrder $record): ?string => $record->invoice === null ? null : InvoicePdfController::url($record->invoice), shouldOpenInNewTab: true)
                            ->color('primary')
                            ->visible(fn (SalesOrder $record): bool => $record->invoice !== null),
                        TextEntry::make('invoice.due_on')
                            ->label(__('sales.fields.due_on'))
                            ->date()
                            ->color(fn (SalesOrder $record): ?string => $record->invoice?->isOverdue() ? 'danger' : null)
                            ->visible(fn (SalesOrder $record): bool => $record->invoice !== null),
                        TextEntry::make('fulfilled_at')
                            ->label(__('sales.fields.fulfilled_at'))
                            ->dateTime()
                            ->visible(fn (SalesOrder $record): bool => $record->fulfilled_at !== null),
                        TextEntry::make('channel')
                            ->label(__('sales.fields.channel'))
                            ->visible(fn (SalesOrder $record): bool => $record->external_ref !== null || $record->delivery !== null),
                        TextEntry::make('note')->label(__('sales.fields.note'))->placeholder(__('sales.none'))->columnSpanFull(),
                    ]),
                OnlineOrder::section(),
                RepeatableEntry::make('items')
                    ->label(__('sales.fields.items'))
                    ->table(LineItemTable::columns())
                    ->schema([
                        TextEntry::make('item')
                            ->label(__('sales.fields.item'))
                            ->state(fn (SalesOrderItem $record): string => (string) StockItem::label($record->variant))
                            ->belowContent(fn (SalesOrderItem $record): ?string => $record->batch?->label()),
                        TextEntry::make('quantity')->label(__('sales.fields.quantity'))->formatStateUsing(fn ($state): string => Quantity::format($state))->alignEnd(),
                        TextEntry::make('returned_quantity')
                            ->label(__('sales.fields.returned'))
                            ->formatStateUsing(fn ($state): string => (float) $state > 0 ? Quantity::format($state) : __('sales.none'))
                            ->alignEnd(),
                        TextEntry::make('unit_price')
                            ->label(__('sales.fields.unit_price'))
                            ->state(fn (SalesOrderItem $record): string => MoneyFormatter::unitAmount($record->unit_price, $record->order->currency))
                            ->alignEnd(),
                        TextEntry::make('discount_rate')->label(__('sales.fields.discount'))->formatStateUsing(fn (string $state): string => TaxRate::formatRate($state))->alignEnd(),
                        TextEntry::make('tax_rate')->label(__('sales.fields.tax_rate'))->formatStateUsing(fn (string $state): string => TaxRate::formatRate($state))->alignEnd(),
                        TextEntry::make('line_total')
                            ->label(__('sales.fields.line_total'))
                            ->state(fn (SalesOrderItem $record): string => MoneyFormatter::format($record->lineTotal()))
                            ->alignEnd(),
                    ]),
                Grid::make(['default' => 1, 'md' => 2])
                    ->schema([
                        Grid::make(1)
                            ->schema([
                                RepeatableEntry::make('payments')
                                    ->label(__('sales.payments'))
                                    ->placeholder(__('sales.help.no_payments'))
                                    ->table(LineItemTable::columns())
                                    ->schema([
                                        TextEntry::make('number')->label(__('sales.fields.number'))->belowContent(fn (SalesPayment $record): ?string => $record->reference),
                                        TextEntry::make('paid_on')->label(__('sales.fields.paid_on'))->date(),
                                        TextEntry::make('method')->label(__('sales.fields.method'))->badge()->color(fn (SalesPayment $record): string => $record->kind->getColor()),
                                        TextEntry::make('amount')
                                            ->label(__('sales.fields.amount'))
                                            ->state(fn (SalesPayment $record): string => ($record->kind === PaymentKind::Refund ? '−' : '').MoneyFormatter::format($record->amount))
                                            ->alignEnd(),
                                    ]),
                                RepeatableEntry::make('returns')
                                    ->label(__('sales.returns'))
                                    ->placeholder(__('sales.help.no_returns'))
                                    ->visible(fn (SalesOrder $record): bool => $record->status->isFulfilled())
                                    ->table(LineItemTable::columns())
                                    ->schema([
                                        TextEntry::make('number')
                                            ->label(__('sales.fields.number'))
                                            ->url(fn (SalesReturn $record): string => SalesReturnResource::getUrl('view', ['record' => $record]))
                                            ->color('primary'),
                                        TextEntry::make('returned_on')->label(__('sales.fields.returned_on'))->date(),
                                        TextEntry::make('credit_total')
                                            ->label(__('sales.fields.credit'))
                                            ->state(fn (SalesReturn $record): string => MoneyFormatter::format($record->credit_total))
                                            ->alignEnd(),
                                    ]),
                            ]),
                        Section::make()
                            ->schema([
                                self::moneyEntry('subtotal', __('sales.fields.subtotal')),
                                self::moneyEntry('discount_total', __('sales.fields.discount_total'), negative: true)
                                    ->visible(fn (SalesOrder $record): bool => ! $record->discount_total->isZero()),
                                self::moneyEntry('tax_total', __('sales.fields.tax')),
                                self::moneyEntry('total', __('sales.fields.total'))->weight('bold'),
                                self::moneyEntry('base_total', fn (): string => __('sales.fields.base_total', ['currency' => Tenant::baseCurrency()]))
                                    ->visible(fn (SalesOrder $record): bool => $record->isForeignCurrency())
                                    ->color('gray'),
                                self::moneyEntry('returned_total', __('sales.fields.returned_total'), negative: true)
                                    ->visible(fn (SalesOrder $record): bool => ! $record->returned_total->isZero()),
                                self::moneyEntry('paid_total', __('sales.fields.paid_total'), negative: true)
                                    ->visible(fn (SalesOrder $record): bool => ! $record->isDraft()),
                                TextEntry::make('balance')
                                    ->label(__('sales.fields.balance'))
                                    ->state(fn (SalesOrder $record): string => MoneyFormatter::format($record->balance()))
                                    ->color(fn (SalesOrder $record): ?string => $record->balance()->isPositive() ? 'danger' : null)
                                    ->weight('bold')
                                    ->alignEnd()
                                    ->inlineLabel()
                                    ->visible(fn (SalesOrder $record): bool => ! $record->isDraft()),
                            ]),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        $hasShop = Storefront::current() !== null;

        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['customer', 'delivery']))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('number')
                    ->label(__('sales.fields.number'))
                    ->searchable(query: fn (Builder $query, string $search) => $query->where(fn (Builder $query) => $query
                        ->whereAny(['number', 'customer_reference', 'external_ref'], 'like', "%{$search}%")
                        // Customers of the online shop call with their name or number.
                        ->orWhereHas('delivery', fn (Builder $query) => $query
                            ->where('name', 'like', "%{$search}%")
                            ->orWhere('phone', 'like', '%'.(BdPhone::normalise($search) ?? $search).'%'))))
                    ->weight('bold')
                    ->description(fn (SalesOrder $record): string => $record->customerName())->wrap(),
                TextColumn::make('status')->label(__('sales.fields.status'))->badge(),
                TextColumn::make('payment_status')
                    ->label(__('sales.fields.payment_status'))
                    ->badge()
                    ->visibleFrom('sm'),
                TextColumn::make('delivery_status')
                    ->label(__('shop.order.delivery'))
                    ->state(fn (SalesOrder $record): ?string => OnlineOrder::deliveryLabel($record))
                    ->badge()
                    ->color(fn (SalesOrder $record): string => OnlineOrder::deliveryColor($record))
                    ->placeholder(__('sales.none'))
                    ->visible($hasShop)
                    ->visibleFrom('lg'),
                TextColumn::make('total')
                    ->label(__('sales.fields.total'))
                    ->state(fn (SalesOrder $record): string => MoneyFormatter::format($record->total))
                    ->alignEnd()->visibleFrom('md'),
                TextColumn::make('ordered_on')->label(__('sales.fields.ordered_on'))->date()->sortable()->visibleFrom('md'),
            ])
            ->filters([
                SelectFilter::make('status')->label(__('sales.fields.status'))->options(SalesOrderStatus::class)->multiple(),
                SelectFilter::make('payment_status')->label(__('sales.fields.payment_status'))->options(PaymentStatus::class)->multiple(),
                SelectFilter::make('channel')->label(__('sales.fields.channel'))->options(SalesChannel::class),
                SelectFilter::make('delivery')
                    ->label(__('shop.order.delivery'))
                    ->options(DeliveryStatus::class)
                    ->visible($hasShop)
                    ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null, fn (Builder $query, string $status) => $query
                        ->whereNot('status', SalesOrderStatus::Cancelled)
                        ->whereHas('delivery', fn (Builder $query) => SalesOrderDelivery::whereAwaitingPayment($query, false)->where('status', $status)))),
                SelectFilter::make('customer_id')->label(__('sales.customer'))->relationship('customer', 'name')->searchable()->preload(),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSalesOrders::route('/'),
            'create' => CreateSalesOrder::route('/create'),
            'view' => ViewSalesOrder::route('/{record}'),
            'edit' => EditSalesOrder::route('/{record}/edit'),
            'return' => ReturnGoods::route('/{record}/return'),
        ];
    }

    private static function percentInput(string $name, string $label): TextInput
    {
        return TextInput::make($name)
            ->label($label)
            ->suffix('%')
            ->default('0')
            ->required()
            ->inputMode('decimal')
            ->rule('numeric')
            ->minValue(0)
            ->maxValue(100)
            ->rule('decimal:0,4');
    }

    /**
     * An order amount, label left and figure right; amounts taken off the total shown with a minus.
     */
    private static function moneyEntry(string $attribute, string|Closure $label, bool $negative = false): TextEntry
    {
        return TextEntry::make($attribute)
            ->label($label)
            ->state(function (SalesOrder $record) use ($attribute, $negative): string {
                /** @var Money $amount */
                $amount = $record->getAttribute($attribute);

                return ($negative ? '−' : '').MoneyFormatter::format($amount);
            })
            ->alignEnd()
            ->inlineLabel();
    }
}

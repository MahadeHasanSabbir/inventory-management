<?php

namespace App\Filament\App\Resources\StockAdjustments;

use App\Enums\AdjustmentReason;
use App\Enums\DocumentStatus;
use App\Enums\TrackingMode;
use App\Filament\App\Resources\StockAdjustments\Pages\CreateStockAdjustment;
use App\Filament\App\Resources\StockAdjustments\Pages\EditStockAdjustment;
use App\Filament\App\Resources\StockAdjustments\Pages\ListStockAdjustments;
use App\Filament\App\Resources\StockAdjustments\Pages\ViewStockAdjustment;
use App\Filament\App\Support\Inventory\StockItem;
use App\Filament\App\Support\Inventory\WarehouseSelect;
use App\Filament\App\Support\Tenant;
use App\Models\StockAdjustment;
use App\Models\StockAdjustmentLine;
use App\Support\Inventory\Quantity;
use BackedEnum;
use Closure;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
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

class StockAdjustmentResource extends Resource
{
    protected static ?string $model = StockAdjustment::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAdjustmentsHorizontal;

    protected static ?int $navigationSort = 20;

    protected static ?string $recordTitleAttribute = 'number';

    public static function getNavigationGroup(): ?string
    {
        return __('navigation.inventory');
    }

    public static function getModelLabel(): string
    {
        return __('inventory.adjustment');
    }

    public static function getPluralModelLabel(): string
    {
        return __('inventory.adjustments');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make()
                    ->columns(['default' => 1, 'md' => 2])
                    ->schema([
                        WarehouseSelect::make(),
                        Select::make('reason')
                            ->label(__('inventory.fields.reason'))
                            ->options(AdjustmentReason::class)
                            ->default(AdjustmentReason::Correction)
                            ->required()
                            ->native(false),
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
                            ->label(__('inventory.fields.change'))
                            ->helperText(__('inventory.help.quantity_change'))
                            ->required()
                            ->inputMode('decimal')
                            ->rule('numeric')
                            ->rule('decimal:0,3')
                            ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                                if (is_numeric($value) && (float) $value === 0.0) {
                                    $fail(__('inventory.errors.zero_change'));
                                }
                            })
                            ->live(onBlur: true),
                        TextInput::make('unit_cost')
                            ->label(__('inventory.fields.unit_cost'))
                            ->helperText(__('inventory.help.unit_cost'))
                            ->prefix(fn (): string => Tenant::baseCurrency())
                            ->inputMode('decimal')
                            ->rule('numeric')
                            ->minValue(0)
                            ->rule('decimal:0,6')
                            ->visible(fn (Get $get): bool => self::adding($get)),
                        Select::make('batch_id')
                            ->label(__('inventory.fields.batch'))
                            ->helperText(fn (Get $get): ?string => self::adding($get) ? __('inventory.help.new_lot') : null)
                            ->options(fn (Get $get): array => StockItem::batchOptions($get('product_variant_id')))
                            ->visible(StockItem::tracks(TrackingMode::Batch))
                            ->required(fn (Get $get): bool => self::adding($get) && blank($get('lot_number')))
                            ->live(),
                        TextInput::make('lot_number')
                            ->label(__('inventory.fields.lot_number'))
                            ->maxLength(64)
                            ->visible(fn (Get $get): bool => self::newLot($get)),
                        DatePicker::make('manufactured_on')
                            ->label(__('inventory.fields.manufactured_on'))
                            ->visible(fn (Get $get): bool => self::newLot($get)),
                        DatePicker::make('expires_on')
                            ->label(__('inventory.fields.expires_on'))
                            ->afterOrEqual('manufactured_on')
                            ->visible(fn (Get $get): bool => self::newLot($get)),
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

    private static function adding(Get $get): bool
    {
        return is_numeric($get('quantity')) && (float) $get('quantity') > 0;
    }

    private static function newLot(Get $get): bool
    {
        return StockItem::trackingOf($get('product_variant_id')) === TrackingMode::Batch
            && self::adding($get)
            && blank($get('batch_id'));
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
                        TextEntry::make('warehouse.name')->label(__('inventory.fields.warehouse')),
                        TextEntry::make('reason')->label(__('inventory.fields.reason')),
                        TextEntry::make('posted_at')->label(__('inventory.fields.posted_at'))->dateTime()->placeholder(__('inventory.none')),
                        TextEntry::make('postedBy.name')->label(__('inventory.fields.user'))->placeholder(__('inventory.none')),
                        TextEntry::make('note')->label(__('inventory.fields.note'))->placeholder(__('inventory.none'))->columnSpanFull(),
                    ]),
                RepeatableEntry::make('lines')
                    ->label(__('inventory.fields.lines'))
                    ->table([
                        TableColumn::make(__('inventory.fields.item')),
                        TableColumn::make(__('inventory.fields.batch')),
                        TableColumn::make(__('inventory.fields.change'))->alignEnd(),
                        TableColumn::make(__('inventory.fields.serials')),
                    ])
                    ->schema([
                        TextEntry::make('item')->state(fn (StockAdjustmentLine $record): string => (string) StockItem::label($record->variant)),
                        TextEntry::make('lot')->state(fn (StockAdjustmentLine $record): string => $record->batch->lot_number ?? $record->lot_number ?? __('inventory.none')),
                        TextEntry::make('quantity')->formatStateUsing(fn ($state): string => Quantity::signed($state))->alignEnd(),
                        TextEntry::make('serials')->state(fn (StockAdjustmentLine $record): string => implode(', ', $record->serials ?? []) ?: __('inventory.none')),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('warehouse')->withCount('lines'))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('number')
                    ->label(__('inventory.fields.number'))
                    ->searchable()
                    ->weight('bold')
                    ->description(fn (StockAdjustment $record): string => $record->reason->getLabel()),
                TextColumn::make('warehouse.name')->label(__('inventory.fields.warehouse'))->visibleFrom('md'),
                TextColumn::make('status')->label(__('inventory.fields.status'))->badge(),
                TextColumn::make('lines_count')->label(__('inventory.fields.lines'))->alignEnd()->visibleFrom('sm'),
                TextColumn::make('created_at')->label(__('inventory.fields.created_at'))->date()->visibleFrom('lg'),
                TextColumn::make('posted_at')->label(__('inventory.fields.posted_at'))->dateTime()->placeholder(__('inventory.none'))->visibleFrom('md'),
            ])
            ->filters([
                SelectFilter::make('status')->label(__('inventory.fields.status'))->options(DocumentStatus::class),
                SelectFilter::make('warehouse_id')->label(__('inventory.fields.warehouse'))->relationship('warehouse', 'name'),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListStockAdjustments::route('/'),
            'create' => CreateStockAdjustment::route('/create'),
            'view' => ViewStockAdjustment::route('/{record}'),
            'edit' => EditStockAdjustment::route('/{record}/edit'),
        ];
    }
}

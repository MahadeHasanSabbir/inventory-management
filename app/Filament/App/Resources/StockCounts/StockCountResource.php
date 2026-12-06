<?php

namespace App\Filament\App\Resources\StockCounts;

use App\Enums\DocumentStatus;
use App\Filament\App\Resources\StockCounts\Pages\CountStock;
use App\Filament\App\Resources\StockCounts\Pages\CreateStockCount;
use App\Filament\App\Resources\StockCounts\Pages\ListStockCounts;
use App\Filament\App\Resources\StockCounts\Pages\ViewStockCount;
use App\Filament\App\Support\Inventory\StockItem;
use App\Filament\App\Support\Inventory\WarehouseSelect;
use App\Models\Category;
use App\Models\StockCount;
use App\Models\StockCountLine;
use App\Support\Inventory\Quantity;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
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

class StockCountResource extends Resource
{
    protected static ?string $model = StockCount::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentCheck;

    protected static ?int $navigationSort = 40;

    protected static ?string $recordTitleAttribute = 'number';

    public static function getNavigationGroup(): ?string
    {
        return __('navigation.inventory');
    }

    public static function getModelLabel(): string
    {
        return __('inventory.count');
    }

    public static function getPluralModelLabel(): string
    {
        return __('inventory.counts');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(['default' => 1, 'md' => 2])
            ->components([
                WarehouseSelect::make(),
                Textarea::make('note')
                    ->label(__('inventory.fields.note'))
                    ->rows(2)
                    ->maxLength(1000)
                    ->columnSpanFull(),
                // Not stored: whether to list the warehouse's stock straight away.
                Toggle::make('fill_lines')
                    ->label(__('inventory.actions.fill_lines'))
                    ->helperText(__('inventory.help.count_lines'))
                    ->default(true)
                    ->live()
                    ->dehydrated(false),
                self::categoryField()
                    ->visible(fn (Get $get): bool => (bool) $get('fill_lines'))
                    ->dehydrated(false),
            ]);
    }

    public static function categoryField(): Select
    {
        return Select::make('category_id')
            ->label(__('inventory.fields.category'))
            ->placeholder(__('inventory.none'))
            ->options(fn (): array => Category::options())
            ->searchable();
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
                        TextEntry::make('posted_at')->label(__('inventory.fields.posted_at'))->dateTime()->placeholder(__('inventory.none')),
                        TextEntry::make('note')->label(__('inventory.fields.note'))->placeholder(__('inventory.none'))->columnSpanFull(),
                    ]),
                RepeatableEntry::make('lines')
                    ->label(__('inventory.fields.lines'))
                    ->table([
                        TableColumn::make(__('inventory.fields.item')),
                        TableColumn::make(__('inventory.fields.batch')),
                        TableColumn::make(__('inventory.fields.expected'))->alignEnd(),
                        TableColumn::make(__('inventory.fields.counted'))->alignEnd(),
                        TableColumn::make(__('inventory.fields.difference'))->alignEnd(),
                    ])
                    ->schema([
                        TextEntry::make('item')->state(fn (StockCountLine $record): string => (string) StockItem::label($record->variant)),
                        TextEntry::make('lot')->state(fn (StockCountLine $record): string => $record->batch->lot_number ?? __('inventory.none')),
                        TextEntry::make('expected')->formatStateUsing(fn ($state): string => Quantity::format($state))->alignEnd(),
                        TextEntry::make('counted')->formatStateUsing(fn ($state): string => Quantity::format($state))->placeholder(__('inventory.none'))->alignEnd(),
                        TextEntry::make('difference')
                            ->state(fn (StockCountLine $record): string => self::difference($record))
                            ->color(fn (StockCountLine $record): ?string => self::differenceColor($record))
                            ->alignEnd(),
                    ]),
            ]);
    }

    public static function difference(StockCountLine $line): string
    {
        if ($line->counted === null) {
            return '';
        }

        $difference = (float) $line->counted - (float) $line->expected;

        return Quantity::signed($difference);
    }

    public static function differenceColor(StockCountLine $line): ?string
    {
        if ($line->counted === null) {
            return null;
        }

        return match ((float) $line->counted <=> (float) $line->expected) {
            1 => 'success',
            -1 => 'danger',
            default => null,
        };
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('warehouse')->withCount([
                'lines',
                'lines as counted_count' => fn (Builder $lines) => $lines->whereNotNull('counted'),
            ]))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('number')
                    ->label(__('inventory.fields.number'))
                    ->searchable()
                    ->weight('bold')
                    ->description(fn (StockCount $record): string => $record->warehouse->name),
                TextColumn::make('status')->label(__('inventory.fields.status'))->badge(),
                TextColumn::make('progress')
                    ->label(__('inventory.fields.counted'))
                    ->state(fn (StockCount $record): string => $record->getAttribute('counted_count').' / '.$record->getAttribute('lines_count'))
                    ->alignEnd(),
                TextColumn::make('created_at')->label(__('inventory.fields.created_at'))->date()->visibleFrom('md'),
                TextColumn::make('posted_at')->label(__('inventory.fields.posted_at'))->dateTime()->placeholder(__('inventory.none'))->visibleFrom('lg'),
            ])
            ->filters([
                SelectFilter::make('status')->label(__('inventory.fields.status'))->options(DocumentStatus::class),
                SelectFilter::make('warehouse_id')->label(__('inventory.fields.warehouse'))->relationship('warehouse', 'name'),
            ])
            ->recordUrl(fn (StockCount $record): string => static::canEdit($record)
                ? static::getUrl('count', ['record' => $record])
                : static::getUrl('view', ['record' => $record]))
            ->recordActions([
                Action::make('count')
                    ->label(__('inventory.count'))
                    ->icon(Heroicon::OutlinedQrCode)
                    ->url(fn (StockCount $record): string => static::getUrl('count', ['record' => $record]))
                    ->visible(fn (StockCount $record): bool => static::canEdit($record)),
                ViewAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListStockCounts::route('/'),
            'create' => CreateStockCount::route('/create'),
            'view' => ViewStockCount::route('/{record}'),
            'count' => CountStock::route('/{record}/count'),
        ];
    }
}

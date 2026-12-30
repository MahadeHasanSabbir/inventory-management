<?php

namespace App\Filament\App\Resources\Suppliers;

use App\Enums\PurchaseOrderStatus;
use App\Filament\App\Resources\Suppliers\Pages\ManageSuppliers;
use App\Filament\App\Support\Tenant;
use App\Models\Supplier;
use App\Support\Localization\Regions;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class SupplierResource extends Resource
{
    protected static ?string $model = Supplier::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingStorefront;

    protected static ?int $navigationSort = 20;

    protected static ?string $recordTitleAttribute = 'name';

    public static function getNavigationGroup(): ?string
    {
        return __('navigation.purchasing');
    }

    public static function getModelLabel(): string
    {
        return __('purchasing.supplier');
    }

    public static function getPluralModelLabel(): string
    {
        return __('purchasing.suppliers');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(['default' => 1, 'md' => 2])
            ->components([
                TextInput::make('name')
                    ->label(__('purchasing.fields.name'))
                    ->required()
                    ->maxLength(160),
                TextInput::make('code')
                    ->label(__('purchasing.fields.code'))
                    ->maxLength(30)
                    ->alphaDash()
                    ->scopedUnique(ignoreRecord: true),
                TextInput::make('contact_name')
                    ->label(__('purchasing.fields.contact_name'))
                    ->maxLength(120),
                TextInput::make('phone')
                    ->label(__('purchasing.fields.phone'))
                    ->tel()
                    ->maxLength(40),
                TextInput::make('email')
                    ->label(__('purchasing.fields.email'))
                    ->email()
                    ->maxLength(255),
                TextInput::make('tax_number')
                    ->label(__('purchasing.fields.tax_number'))
                    ->maxLength(60),
                Select::make('currency')
                    ->label(__('purchasing.fields.currency'))
                    ->helperText(__('purchasing.help.supplier_currency'))
                    ->options(fn (): array => Regions::currencies())
                    ->in(fn (): array => array_keys(Regions::currencies()))
                    ->default(fn (): string => Tenant::baseCurrency())
                    ->searchable()
                    ->required(),
                TextInput::make('lead_time_days')
                    ->label(__('purchasing.fields.lead_time_days'))
                    ->helperText(__('purchasing.help.lead_time'))
                    ->integer()
                    ->inputMode('numeric')
                    ->minValue(0)
                    ->maxValue(365),
                Textarea::make('address')
                    ->label(__('purchasing.fields.address'))
                    ->rows(2)
                    ->maxLength(1000)
                    ->columnSpanFull(),
                Textarea::make('note')
                    ->label(__('purchasing.fields.note'))
                    ->rows(2)
                    ->maxLength(2000)
                    ->columnSpanFull(),
                Toggle::make('is_active')
                    ->label(__('purchasing.fields.active'))
                    ->helperText(__('purchasing.help.deactivate_supplier'))
                    ->default(true),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->modifyQueryUsing(fn (Builder $query) => $query
                ->withCount(['purchaseOrders as open_orders_count' => fn (Builder $orders) => $orders->whereIn('status', PurchaseOrderStatus::open())])
                ->withExists('purchaseOrders'))
            ->columns([
                TextColumn::make('name')
                    ->label(__('purchasing.fields.name'))
                    ->description(fn (Supplier $record): ?string => $record->code)
                    ->searchable(['name', 'code', 'contact_name', 'phone', 'email'])
                    ->sortable()
                    ->weight('bold'),
                TextColumn::make('contact_name')
                    ->label(__('purchasing.fields.contact_name'))
                    ->description(fn (Supplier $record): ?string => $record->phone)
                    ->placeholder(__('purchasing.none'))
                    ->visibleFrom('md'),
                TextColumn::make('currency')->label(__('purchasing.fields.currency'))->badge(),
                TextColumn::make('open_orders_count')
                    ->label(__('purchasing.fields.open_orders'))
                    ->alignEnd()
                    ->visibleFrom('sm'),
                TextColumn::make('lead_time_days')
                    ->label(__('purchasing.fields.lead_time_days'))
                    ->placeholder(__('purchasing.none'))
                    ->alignEnd()
                    ->visibleFrom('lg'),
                IconColumn::make('is_active')->label(__('purchasing.fields.active'))->boolean()->visibleFrom('md'),
            ])
            ->filters([
                TernaryFilter::make('is_active')->label(__('purchasing.fields.active')),
            ])
            ->recordActions([
                EditAction::make(),
                // Hidden by the policy once the supplier has orders.
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageSuppliers::route('/'),
        ];
    }
}

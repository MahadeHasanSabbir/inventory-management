<?php

namespace App\Filament\App\Resources\Customers;

use App\Enums\SalesOrderStatus;
use App\Filament\App\Resources\Customers\Pages\ManageCustomers;
use App\Filament\App\Support\Tenant;
use App\Models\Customer;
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

class CustomerResource extends Resource
{
    protected static ?string $model = Customer::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static ?int $navigationSort = 30;

    protected static ?string $recordTitleAttribute = 'name';

    public static function getNavigationGroup(): ?string
    {
        return __('navigation.sales');
    }

    public static function getModelLabel(): string
    {
        return __('sales.customer');
    }

    public static function getPluralModelLabel(): string
    {
        return __('sales.customers');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(['default' => 1, 'md' => 2])
            ->components([
                TextInput::make('name')
                    ->label(__('sales.fields.name'))
                    ->required()
                    ->maxLength(160),
                TextInput::make('code')
                    ->label(__('sales.fields.code'))
                    ->maxLength(30)
                    ->alphaDash()
                    ->scopedUnique(ignoreRecord: true),
                TextInput::make('contact_name')
                    ->label(__('sales.fields.contact_name'))
                    ->maxLength(120),
                TextInput::make('phone')
                    ->label(__('sales.fields.phone'))
                    ->tel()
                    ->maxLength(40),
                TextInput::make('email')
                    ->label(__('sales.fields.email'))
                    ->email()
                    ->maxLength(255),
                TextInput::make('tax_number')
                    ->label(__('sales.fields.tax_number'))
                    ->maxLength(60),
                Select::make('currency')
                    ->label(__('sales.fields.currency'))
                    ->helperText(__('sales.help.customer_currency'))
                    ->options(fn (): array => Regions::currencies())
                    ->in(fn (): array => array_keys(Regions::currencies()))
                    ->default(fn (): string => Tenant::baseCurrency())
                    ->searchable()
                    ->required(),
                TextInput::make('payment_terms_days')
                    ->label(__('sales.fields.payment_terms_days'))
                    ->helperText(__('sales.help.payment_terms'))
                    ->integer()
                    ->inputMode('numeric')
                    ->minValue(0)
                    ->maxValue(365),
                Textarea::make('address')
                    ->label(__('sales.fields.address'))
                    ->rows(2)
                    ->maxLength(1000)
                    ->columnSpanFull(),
                Textarea::make('note')
                    ->label(__('sales.fields.note'))
                    ->rows(2)
                    ->maxLength(2000)
                    ->columnSpanFull(),
                Toggle::make('is_active')
                    ->label(__('sales.fields.active'))
                    ->helperText(__('sales.help.deactivate_customer'))
                    ->default(true),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->modifyQueryUsing(fn (Builder $query) => $query
                ->withCount(['salesOrders as open_orders_count' => fn (Builder $orders) => $orders->where('status', SalesOrderStatus::Confirmed)])
                ->withExists('salesOrders'))
            ->columns([
                TextColumn::make('name')
                    ->label(__('sales.fields.name'))
                    ->description(fn (Customer $record): ?string => $record->code)
                    ->searchable(['name', 'code', 'contact_name', 'phone', 'email'])
                    ->sortable()
                    ->weight('bold'),
                TextColumn::make('phone')
                    ->label(__('sales.fields.phone'))
                    ->description(fn (Customer $record): ?string => $record->contact_name)
                    ->placeholder(__('sales.none'))
                    ->visibleFrom('md'),
                TextColumn::make('currency')->label(__('sales.fields.currency'))->badge(),
                TextColumn::make('open_orders_count')
                    ->label(__('sales.fields.open_orders'))
                    ->alignEnd()
                    ->visibleFrom('sm'),
                TextColumn::make('payment_terms_days')
                    ->label(__('sales.fields.payment_terms_days'))
                    ->placeholder(__('sales.none'))
                    ->alignEnd()
                    ->visibleFrom('lg'),
                IconColumn::make('is_active')->label(__('sales.fields.active'))->boolean()->visibleFrom('md'),
            ])
            ->filters([
                TernaryFilter::make('is_active')->label(__('sales.fields.active')),
            ])
            ->recordActions([
                EditAction::make(),
                // Hidden by the policy once the customer has orders.
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageCustomers::route('/'),
        ];
    }
}

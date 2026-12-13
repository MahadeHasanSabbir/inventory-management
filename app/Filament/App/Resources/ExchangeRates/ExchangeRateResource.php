<?php

namespace App\Filament\App\Resources\ExchangeRates;

use App\Filament\App\Resources\ExchangeRates\Pages\ManageExchangeRates;
use App\Filament\App\Support\Tenant;
use App\Models\ExchangeRate;
use App\Support\Localization\Regions;
use App\Support\Money\MoneyFormatter;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Rates from other currencies into the company's base currency.
 */
class ExchangeRateResource extends Resource
{
    protected static ?string $model = ExchangeRate::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCurrencyDollar;

    protected static ?int $navigationSort = 80;

    public static function getNavigationGroup(): ?string
    {
        return __('navigation.settings');
    }

    public static function getModelLabel(): string
    {
        return __('currency.exchange_rate');
    }

    public static function getPluralModelLabel(): string
    {
        return __('currency.exchange_rates');
    }

    /**
     * @return array<string, string>
     */
    private static function foreignCurrencies(): array
    {
        return array_diff_key(Regions::currencies(), [Tenant::baseCurrency() => true]);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(['default' => 1, 'md' => 3])
            ->components([
                Select::make('currency')
                    ->label(__('currency.fields.currency'))
                    ->options(fn (): array => self::foreignCurrencies())
                    ->in(fn (): array => array_keys(self::foreignCurrencies()))
                    ->searchable()
                    ->required()
                    ->live(),
                TextInput::make('rate')
                    ->label(__('currency.fields.rate'))
                    ->helperText(fn (Get $get): string => __('currency.help.rate', [
                        'currency' => $get('currency') ?: '…',
                        'base' => Tenant::baseCurrency(),
                    ]))
                    ->required()
                    ->numeric()
                    ->inputMode('decimal')
                    ->rule('gt:0')
                    ->maxValue(9_999_999_999)
                    ->rule('decimal:0,10')
                    ->suffix(fn (): string => Tenant::baseCurrency()),
                DatePicker::make('effective_on')
                    ->label(__('currency.fields.effective_on'))
                    ->required()
                    ->native(false)
                    ->default(fn (): string => now(Tenant::company()->timezone)->toDateString())
                    ->scopedUnique(
                        ignoreRecord: true,
                        modifyQueryUsing: fn (Builder $query, Get $get) => $query->where('currency', $get('currency')),
                    )
                    ->validationMessages(['unique' => __('currency.errors.duplicate_date')]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('effective_on', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with('creator'))
            ->columns([
                TextColumn::make('currency')
                    ->label(__('currency.fields.currency'))
                    ->badge()
                    ->searchable(),
                TextColumn::make('rate')
                    ->label(__('currency.fields.rate'))
                    ->formatStateUsing(fn (string $state, ExchangeRate $record): string => MoneyFormatter::rateLabel($record->currency, $state, Tenant::baseCurrency())),
                TextColumn::make('effective_on')
                    ->label(__('currency.fields.effective_on'))
                    ->date()
                    ->sortable()->visibleFrom('md'),
                TextColumn::make('creator.name')
                    ->label(__('currency.fields.created_by'))
                    ->visibleFrom('lg'),
            ])
            ->filters([
                SelectFilter::make('currency')
                    ->label(__('currency.fields.currency'))
                    ->options(fn (): array => ExchangeRate::query()->distinct()->orderBy('currency')->pluck('currency', 'currency')->all()),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->emptyStateDescription(fn (): string => __('currency.help.empty', ['base' => Tenant::baseCurrency()]));
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageExchangeRates::route('/'),
        ];
    }
}

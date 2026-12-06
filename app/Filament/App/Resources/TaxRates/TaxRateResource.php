<?php

namespace App\Filament\App\Resources\TaxRates;

use App\Filament\App\Resources\TaxRates\Pages\ManageTaxRates;
use App\Models\TaxRate;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class TaxRateResource extends Resource
{
    protected static ?string $model = TaxRate::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedReceiptPercent;

    protected static ?int $navigationSort = 50;

    protected static ?string $recordTitleAttribute = 'name';

    public static function getNavigationGroup(): ?string
    {
        return __('navigation.catalog');
    }

    public static function getModelLabel(): string
    {
        return __('catalog.tax_rate');
    }

    public static function getPluralModelLabel(): string
    {
        return __('catalog.tax_rates');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(['default' => 1, 'md' => 2])
            ->components([
                TextInput::make('name')
                    ->label(__('catalog.fields.name'))
                    ->required()
                    ->maxLength(80)
                    ->scopedUnique(ignoreRecord: true),
                TextInput::make('rate')
                    ->label(__('catalog.fields.tax_rate_percent'))
                    ->required()
                    ->numeric()
                    ->inputMode('decimal')
                    ->minValue(0)
                    ->maxValue(100)
                    ->rule('decimal:0,4')
                    ->suffix('%'),
                Toggle::make('is_active')
                    ->label(__('catalog.fields.active'))
                    ->default(true)
                    ->inline(false),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->label(__('catalog.fields.name'))->searchable()->sortable(),
                TextColumn::make('rate')
                    ->label(__('catalog.fields.tax_rate_percent'))
                    ->numeric(decimalPlaces: 2)
                    ->suffix('%')
                    ->sortable(),
                IconColumn::make('is_active')->label(__('catalog.fields.active'))->boolean(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageTaxRates::route('/'),
        ];
    }
}

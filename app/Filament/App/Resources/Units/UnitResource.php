<?php

namespace App\Filament\App\Resources\Units;

use App\Filament\App\Resources\Units\Pages\ManageUnits;
use App\Filament\App\Support\Forms\TranslatableInput;
use App\Models\Unit;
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
use Illuminate\Database\Eloquent\Builder;

class UnitResource extends Resource
{
    protected static ?string $model = Unit::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedScale;

    protected static ?int $navigationSort = 40;

    public static function getNavigationGroup(): ?string
    {
        return __('navigation.catalog');
    }

    public static function getModelLabel(): string
    {
        return __('catalog.unit');
    }

    public static function getPluralModelLabel(): string
    {
        return __('catalog.units');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(['default' => 1, 'md' => 2])
            ->components(self::fields());
    }

    /**
     * @return array<int, mixed>
     */
    public static function fields(): array
    {
        return [
            TranslatableInput::make('name', __('catalog.fields.name'), maxLength: 60),
            TextInput::make('code')
                ->label(__('catalog.fields.unit_code'))
                ->helperText(__('catalog.help.unit_code'))
                ->required()
                ->maxLength(16)
                ->scopedUnique(ignoreRecord: true),
            Toggle::make('allows_decimal')
                ->label(__('catalog.fields.allows_decimal'))
                ->helperText(__('catalog.help.allows_decimal'))
                ->inline(false),
        ];
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('code')
            ->modifyQueryUsing(fn (Builder $query) => $query->withCount('products'))
            ->columns([
                TextColumn::make('name')
                    ->label(__('catalog.fields.name'))
                    ->description(fn (Unit $record): string => $record->code)
                    ->searchable(query: fn (Builder $query, string $search) => $query
                        ->where(fn (Builder $query) => $query->whereTranslationLike('name', $search)->orWhere('code', 'like', "%{$search}%"))),
                IconColumn::make('allows_decimal')->label(__('catalog.fields.allows_decimal'))->boolean()->visibleFrom('md'),
                TextColumn::make('products_count')->label(__('catalog.products'))->numeric()->sortable(),
            ])
            ->recordActions([
                EditAction::make(),
                // Hidden by the policy while products use the unit.
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageUnits::route('/'),
        ];
    }
}

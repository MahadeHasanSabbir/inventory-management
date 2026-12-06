<?php

namespace App\Filament\App\Resources\Brands;

use App\Filament\App\Resources\Brands\Pages\ManageBrands;
use App\Models\Brand;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class BrandResource extends Resource
{
    protected static ?string $model = Brand::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTag;

    protected static ?int $navigationSort = 30;

    protected static ?string $recordTitleAttribute = 'name';

    public static function getNavigationGroup(): ?string
    {
        return __('navigation.catalog');
    }

    public static function getModelLabel(): string
    {
        return __('catalog.brand');
    }

    public static function getPluralModelLabel(): string
    {
        return __('catalog.brands');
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
            TextInput::make('name')
                ->label(__('catalog.fields.name'))
                ->required()
                ->maxLength(120),
            TextInput::make('slug')
                ->label(__('catalog.fields.slug'))
                ->helperText(__('catalog.help.slug'))
                ->maxLength(120)
                ->alphaDash()
                ->scopedUnique(ignoreRecord: true),
        ];
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->modifyQueryUsing(fn (Builder $query) => $query->withCount('products'))
            ->columns([
                TextColumn::make('name')->label(__('catalog.fields.name'))->searchable()->sortable(),
                TextColumn::make('slug')->label(__('catalog.fields.slug'))->visibleFrom('md'),
                TextColumn::make('products_count')->label(__('catalog.products'))->numeric()->sortable(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageBrands::route('/'),
        ];
    }
}

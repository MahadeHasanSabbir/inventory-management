<?php

namespace App\Filament\App\Resources\Categories;

use App\Enums\ShopLayout;
use App\Filament\App\Resources\Categories\Pages\ManageCategories;
use App\Filament\App\Support\Forms\ImageUpload;
use App\Filament\App\Support\Forms\TranslatableInput;
use App\Filament\App\Support\Tenant;
use App\Models\Category;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class CategoryResource extends Resource
{
    protected static ?string $model = Category::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static ?int $navigationSort = 20;

    public static function getNavigationGroup(): ?string
    {
        return __('navigation.catalog');
    }

    public static function getModelLabel(): string
    {
        return __('catalog.category');
    }

    public static function getPluralModelLabel(): string
    {
        return __('catalog.categories');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(['default' => 1, 'md' => 2])
            ->components(self::fields());
    }

    /**
     * Also used to create a category from the product form.
     *
     * @return array<int, mixed>
     */
    public static function fields(): array
    {
        return [
            TranslatableInput::make('name', __('catalog.fields.name'), maxLength: 120),
            Select::make('parent_id')
                ->label(__('catalog.fields.parent_category'))
                ->options(fn (?Category $record): array => Category::options(except: $record))
                ->searchable()
                ->placeholder(__('catalog.top_level')),
            TextInput::make('slug')
                ->label(__('catalog.fields.slug'))
                ->helperText(__('catalog.help.slug'))
                ->maxLength(120)
                ->alphaDash()
                ->scopedUnique(ignoreRecord: true),
            TextInput::make('position')
                ->label(__('catalog.fields.position'))
                ->integer()
                ->inputMode('numeric')
                ->minValue(0)
                ->default(0),
            Toggle::make('is_active')
                ->label(__('catalog.fields.active'))
                ->default(true)
                ->inline(false),
            Radio::make('shop_layout')
                ->label(__('shop.fields.layout'))
                ->options(ShopLayout::class)
                ->helperText(__('shop.help.layout'))
                ->visible(Tenant::hasShop(...)),
            ImageUpload::make('image_path', 'categories')
                ->label(__('catalog.fields.image'))
                ->maxSize(2048)
                ->visible(Tenant::hasShop(...)),
        ];
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('position')
            ->modifyQueryUsing(fn (Builder $query) => $query->with('parent')->withCount('products'))
            ->columns([
                TextColumn::make('name')
                    ->label(__('catalog.fields.name'))
                    ->description(fn (Category $record): ?string => $record->parent?->name)
                    ->searchable(query: fn (Builder $query, string $search) => $query->whereTranslationLike('name', $search)),
                TextColumn::make('slug')->label(__('catalog.fields.slug'))->visibleFrom('lg'),
                TextColumn::make('products_count')->label(__('catalog.products'))->numeric()->sortable()->visibleFrom('md'),
                TextColumn::make('position')->label(__('catalog.fields.position'))->sortable()->visibleFrom('md'),
                IconColumn::make('is_active')->label(__('catalog.fields.active'))->boolean(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()->modalDescription(__('catalog.help.delete_category')),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageCategories::route('/'),
        ];
    }
}

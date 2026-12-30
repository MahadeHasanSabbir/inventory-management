<?php

namespace App\Filament\App\Resources\ShopBanners;

use App\Filament\App\Resources\ShopBanners\Pages\ManageShopBanners;
use App\Filament\App\Support\Forms\ImageUpload;
use App\Filament\App\Support\Forms\TranslatableInput;
use App\Models\ShopBanner;
use App\Rules\ShopLink;
use App\Webhooks\WebhookTriggers;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class ShopBannerResource extends Resource
{
    protected static ?string $model = ShopBanner::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPhoto;

    protected static ?int $navigationSort = 20;

    protected static ?string $slug = 'shop-banners';

    public static function getNavigationGroup(): ?string
    {
        return __('navigation.online_shop');
    }

    public static function getModelLabel(): string
    {
        return __('shop.banner');
    }

    public static function getPluralModelLabel(): string
    {
        return __('shop.banners');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(['default' => 1, 'md' => 2])
            ->components([
                TranslatableInput::make('title', __('shop.fields.title'), maxLength: 80),
                TranslatableInput::make('text', __('shop.fields.text'), required: false, maxLength: 160),
                ImageUpload::make('image_path', 'shop')
                    ->label(__('catalog.fields.image'))
                    ->helperText(__('shop.help.banner_image'))
                    ->maxSize(4096)
                    ->columnSpanFull(),
                TextInput::make('link')
                    ->label(__('shop.fields.link'))
                    ->helperText(__('shop.help.link'))
                    ->maxLength(500)
                    ->rule(new ShopLink)
                    ->columnSpanFull(),
                TranslatableInput::make('button', __('shop.fields.button'), required: false, maxLength: 30),
                DateTimePicker::make('starts_at')->label(__('shop.fields.starts_at'))->seconds(false),
                DateTimePicker::make('ends_at')->label(__('shop.fields.ends_at'))->seconds(false)->after('starts_at'),
                TextInput::make('position')
                    ->label(__('catalog.fields.position'))
                    ->integer()
                    ->inputMode('numeric')
                    ->minValue(0)
                    ->maxValue(9999)
                    ->default(0),
                Toggle::make('is_active')->label(__('catalog.fields.active'))->default(true)->inline(false),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('position')
            ->reorderable('position')
            // Reordering updates the rows without model events.
            ->afterReordering(fn () => WebhookTriggers::shopChanged(['shop']))
            ->emptyStateDescription(__('shop.help.banners'))
            ->columns([
                ImageColumn::make('image_path')->label(__('catalog.fields.image'))->disk('public')->visibleFrom('sm'),
                TextColumn::make('title')->label(__('shop.fields.title'))->description(fn (ShopBanner $record): ?string => $record->link)->wrap(),
                TextColumn::make('starts_at')->label(__('shop.fields.starts_at'))->dateTime()->placeholder('—')->visibleFrom('lg'),
                TextColumn::make('ends_at')->label(__('shop.fields.ends_at'))->dateTime()->placeholder('—')->visibleFrom('lg'),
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
            'index' => ManageShopBanners::route('/'),
        ];
    }
}

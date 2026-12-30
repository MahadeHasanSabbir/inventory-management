<?php

namespace App\Filament\App\Resources\ShopPages;

use App\Enums\ShopPageType;
use App\Filament\App\Resources\ShopPages\Pages\CreateShopPage;
use App\Filament\App\Resources\ShopPages\Pages\EditShopPage;
use App\Filament\App\Resources\ShopPages\Pages\ListShopPages;
use App\Filament\App\Support\Forms\ImageUpload;
use App\Filament\App\Support\Forms\TranslatableInput;
use App\Models\ShopPage;
use App\Support\Localization\Locales;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ShopPageResource extends Resource
{
    protected static ?string $model = ShopPage::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static ?int $navigationSort = 30;

    protected static ?string $slug = 'shop-pages';

    public static function getNavigationGroup(): ?string
    {
        return __('navigation.online_shop');
    }

    public static function getModelLabel(): string
    {
        return __('shop.page');
    }

    public static function getPluralModelLabel(): string
    {
        return __('shop.pages');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make(__('shop.sections.content'))
                    ->columns(['default' => 1, 'md' => 2])
                    ->schema([
                        Radio::make('type')
                            ->label(__('shop.fields.page_type'))
                            ->options(ShopPageType::class)
                            ->default(ShopPageType::Page)
                            ->required()
                            ->columnSpanFull(),
                        TranslatableInput::make('title', __('shop.fields.title'), maxLength: 120),
                        TranslatableInput::make('excerpt', __('shop.fields.excerpt'), required: false, multiline: true, maxLength: 300),
                        Tabs::make(__('shop.fields.body'))
                            ->tabs(collect(Locales::options())->map(fn (string $language, string $locale): Tab => Tab::make($language)->schema([
                                RichEditor::make("body.{$locale}")
                                    ->label(__('shop.fields.body'))
                                    ->toolbarButtons([
                                        ['bold', 'italic', 'underline', 'strike', 'link'],
                                        ['h2', 'h3', 'blockquote', 'bulletList', 'orderedList', 'horizontalRule'],
                                        ['undo', 'redo'],
                                    ]),
                            ]))->values()->all())
                            ->columnSpanFull(),
                        ImageUpload::make('image_path', 'shop')
                            ->label(__('catalog.fields.image'))
                            ->maxSize(4096)
                            ->columnSpanFull(),
                    ]),
                Section::make(__('shop.sections.publishing'))
                    ->columns(['default' => 1, 'md' => 2])
                    ->schema([
                        DateTimePicker::make('published_at')
                            ->label(__('shop.fields.published_at'))
                            ->helperText(__('shop.help.published_at'))
                            ->seconds(false),
                        TextInput::make('slug')
                            ->label(__('catalog.fields.slug'))
                            ->helperText(__('catalog.help.slug'))
                            ->maxLength(120)
                            ->alphaDash()
                            ->scopedUnique(ignoreRecord: true),
                        Toggle::make('in_menu')
                            ->label(__('shop.fields.in_menu'))
                            ->helperText(__('shop.help.in_menu'))
                            ->inline(false),
                        TextInput::make('position')
                            ->label(__('catalog.fields.position'))
                            ->integer()
                            ->inputMode('numeric')
                            ->minValue(0)
                            ->maxValue(9999)
                            ->default(0),
                        TranslatableInput::make('meta_title', __('shop.fields.meta_title'), required: false, maxLength: 70),
                        TranslatableInput::make('meta_description', __('shop.fields.meta_description'), required: false, multiline: true, maxLength: 160),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->emptyStateDescription(__('shop.help.pages'))
            ->columns([
                TextColumn::make('title')
                    ->label(__('shop.fields.title'))
                    ->description(fn (ShopPage $record): string => '/'.$record->slug)
                    ->searchable(query: fn (Builder $query, string $search) => $query->whereTranslationLike('title', $search))
                    ->wrap(),
                TextColumn::make('type')->label(__('shop.fields.page_type'))->badge()->visibleFrom('sm'),
                TextColumn::make('published_at')
                    ->label(__('shop.fields.published_at'))
                    ->dateTime()
                    ->placeholder(__('shop.draft'))
                    ->visibleFrom('md'),
                IconColumn::make('in_menu')->label(__('shop.fields.in_menu'))->boolean()->visibleFrom('lg'),
            ])
            ->filters([
                SelectFilter::make('type')->label(__('shop.fields.page_type'))->options(ShopPageType::class),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListShopPages::route('/'),
            'create' => CreateShopPage::route('/create'),
            'edit' => EditShopPage::route('/{record}/edit'),
        ];
    }
}

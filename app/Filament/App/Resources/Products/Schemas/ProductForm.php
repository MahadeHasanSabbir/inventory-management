<?php

namespace App\Filament\App\Resources\Products\Schemas;

use App\Billing\PlanLimits;
use App\Enums\TrackingMode;
use App\Filament\App\Resources\Brands\BrandResource;
use App\Filament\App\Resources\Categories\CategoryResource;
use App\Filament\App\Resources\Units\UnitResource;
use App\Filament\App\Support\Forms\ImageUpload;
use App\Filament\App\Support\Forms\MoneyInput;
use App\Filament\App\Support\Forms\TranslatableInput;
use App\Filament\App\Support\Tenant;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Supplier;
use App\Models\TaxRate;
use App\Models\Unit;
use App\Rules\ValidBarcode;
use App\Support\Barcodes\InternalBarcode;
use Filament\Actions\Action;
use Filament\Forms\Components\KeyValue;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;

class ProductForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                self::details(),
                self::inventory(),
                self::variants(),
                self::shop(),
            ]);
    }

    private static function details(): Section
    {
        return Section::make(__('catalog.sections.details'))
            ->columns(['default' => 1, 'md' => 2])
            ->schema([
                TranslatableInput::make('name', __('catalog.fields.name'), maxLength: 200),
                Select::make('category_id')
                    ->label(__('catalog.category'))
                    ->options(fn (): array => Category::options())
                    ->searchable()
                    ->createOptionForm(CategoryResource::fields())
                    ->createOptionUsing(fn (array $data): int => Category::query()->create($data)->getKey())
                    ->createOptionAction(fn (Action $action) => $action->visible(Gate::allows('create', Category::class))),
                Select::make('brand_id')
                    ->label(__('catalog.brand'))
                    ->options(fn (): array => Brand::query()->orderBy('name')->pluck('name', 'id')->all())
                    ->searchable()
                    ->createOptionForm(BrandResource::fields())
                    ->createOptionUsing(fn (array $data): int => Brand::query()->create($data)->getKey())
                    ->createOptionAction(fn (Action $action) => $action->visible(Gate::allows('create', Brand::class))),
                Select::make('unit_id')
                    ->label(__('catalog.unit'))
                    ->options(fn (): array => Unit::query()->orderBy('code')->get()->mapWithKeys(fn (Unit $unit): array => [$unit->id => $unit->label()])->all())
                    ->searchable()
                    ->createOptionForm(UnitResource::fields())
                    ->createOptionUsing(fn (array $data): int => Unit::query()->create($data)->getKey())
                    ->createOptionAction(fn (Action $action) => $action->visible(Gate::allows('create', Unit::class))),
                Select::make('tax_rate_id')
                    ->label(__('catalog.tax_rate'))
                    ->options(fn (): array => TaxRate::query()->where('is_active', true)->orderBy('name')->get()->mapWithKeys(fn (TaxRate $rate): array => [$rate->id => $rate->label()])->all())
                    ->placeholder(__('catalog.no_tax')),
                TranslatableInput::make('description', __('catalog.fields.description'), required: false, multiline: true, maxLength: 5000),
                ImageUpload::make('image_path')
                    ->label(__('catalog.fields.image'))
                    ->disk(Product::IMAGE_DISK)
                    ->directory(fn (): string => Product::imageDirectory(Tenant::company()->id))
                    ->maxSize(2048),
                Toggle::make('is_active')
                    ->label(__('catalog.fields.active'))
                    ->helperText(__('catalog.help.product_active'))
                    ->default(true)
                    ->inline(false),
            ]);
    }

    private static function inventory(): Section
    {
        return Section::make(__('catalog.sections.inventory'))
            ->columns(['default' => 1, 'md' => 2])
            ->schema([
                Radio::make('tracking_mode')
                    ->label(__('catalog.fields.tracking_mode'))
                    ->options(TrackingMode::class)
                    // Lots and serials need a plan with them; an item already tracked keeps its mode.
                    ->disableOptionWhen(fn (string $value, mixed $state): bool => $value !== TrackingMode::None->value
                        && $value !== ($state instanceof TrackingMode ? $state->value : $state)
                        && ! PlanLimits::hasFeature(Tenant::company(), 'batch_serial'))
                    ->default(TrackingMode::None)
                    ->required(),
                Toggle::make('track_stock')
                    ->label(__('catalog.fields.track_stock'))
                    ->helperText(__('catalog.help.track_stock'))
                    ->default(true)
                    ->inline(false),
            ]);
    }

    private static function variants(): Section
    {
        return Section::make(__('catalog.sections.variants'))
            ->description(__('catalog.help.variants'))
            ->schema([
                Repeater::make('variants')
                    ->hiddenLabel()
                    ->relationship()
                    ->minItems(1)
                    ->defaultItems(1)
                    ->collapsible()
                    ->cloneable()
                    ->itemLabel(fn (array $state): ?string => self::variantLabel($state))
                    ->addActionLabel(__('catalog.add_variant'))
                    ->columns(['default' => 1, 'sm' => 2, 'lg' => 4])
                    ->schema([
                        TextInput::make('sku')
                            ->label(__('catalog.fields.sku'))
                            ->required()
                            ->maxLength(64)
                            ->distinct()
                            ->scopedUnique(ignoreRecord: true, modifyQueryUsing: self::includingDeleted(...)),
                        TextInput::make('barcode')
                            ->label(__('catalog.fields.barcode'))
                            ->maxLength(64)
                            ->rule(new ValidBarcode)
                            ->distinct()
                            ->scopedUnique(ignoreRecord: true, modifyQueryUsing: self::includingDeleted(...))
                            ->suffixAction(
                                Action::make('generateBarcode')
                                    ->label(__('catalog.generate_barcode'))
                                    ->icon(Heroicon::OutlinedSparkles)
                                    ->action(fn (Set $set) => $set('barcode', InternalBarcode::generate())),
                            ),
                        MoneyInput::make('price')
                            ->label(__('catalog.fields.price'))
                            ->required(),
                        MoneyInput::make('cost')
                            ->label(__('catalog.fields.cost'))
                            ->helperText(__('catalog.help.cost'))
                            ->required(),
                        KeyValue::make('options')
                            ->label(__('catalog.fields.options'))
                            ->helperText(__('catalog.help.options'))
                            ->keyLabel(__('catalog.fields.option_name'))
                            ->valueLabel(__('catalog.fields.option_value'))
                            ->columnSpanFull(),
                        TextInput::make('reorder_point')
                            ->label(__('catalog.fields.reorder_point'))
                            ->numeric()
                            ->inputMode('decimal')
                            ->minValue(0)
                            ->rule('decimal:0,3')
                            ->default('0'),
                        TextInput::make('safety_stock')
                            ->label(__('catalog.fields.safety_stock'))
                            ->helperText(__('catalog.help.safety_stock'))
                            ->numeric()
                            ->inputMode('decimal')
                            ->minValue(0)
                            ->rule('decimal:0,3')
                            ->default('0'),
                        TextInput::make('lead_time_days')
                            ->label(__('catalog.fields.lead_time_days'))
                            ->integer()
                            ->inputMode('numeric')
                            ->minValue(0)
                            ->maxValue(365),
                        Select::make('preferred_supplier_id')
                            ->label(__('purchasing.fields.preferred_supplier'))
                            ->helperText(__('purchasing.help.preferred_supplier'))
                            // Built once per request: this field repeats for every variant.
                            ->options(fn (): array => once(fn (): array => Supplier::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all()))
                            ->searchable(),
                        MoneyInput::make('compare_at_price')
                            ->label(__('shop.product.compare_at_price'))
                            ->helperText(__('shop.product.compare_at_price_help'))
                            ->default(null)
                            ->visible(Tenant::hasShop(...)),
                        Toggle::make('is_active')
                            ->label(__('catalog.fields.active'))
                            ->default(true)
                            ->inline(false),
                    ]),
            ]);
    }

    private static function shop(): Section
    {
        return Section::make(__('shop.product.section'))
            ->description(__('shop.product.help'))
            ->visible(Tenant::hasShop(...))
            ->collapsible()
            ->collapsed(fn (?Product $record): bool => $record?->is_online !== true)
            ->columns(['default' => 1, 'md' => 2])
            ->schema([
                Toggle::make('is_online')
                    ->label(__('shop.product.is_online'))
                    ->helperText(__('shop.product.is_online_help'))
                    ->inline(false),
                Toggle::make('is_featured')
                    ->label(__('shop.product.is_featured'))
                    ->helperText(__('shop.product.is_featured_help'))
                    ->inline(false),
                TextInput::make('slug')
                    ->label(__('catalog.fields.slug'))
                    ->helperText(__('shop.product.slug_help'))
                    ->maxLength(120)
                    ->alphaDash()
                    ->scopedUnique(ignoreRecord: true, modifyQueryUsing: self::includingDeleted(...))
                    ->columnSpanFull(),
                ImageUpload::make('gallery')
                    ->label(__('shop.product.gallery'))
                    ->helperText(__('shop.product.gallery_help'))
                    ->directory(fn (): string => Product::imageDirectory(Tenant::company()->id))
                    ->multiple()
                    ->reorderable()
                    ->appendFiles()
                    ->maxFiles(8)
                    ->maxSize(2048)
                    ->columnSpanFull(),
                Repeater::make('specifications')
                    ->label(__('shop.product.specifications'))
                    ->helperText(__('shop.product.specifications_help'))
                    ->defaultItems(0)
                    ->maxItems(40)
                    ->reorderable()
                    ->collapsible()
                    ->itemLabel(fn (array $state): ?string => $state['name'][config('app.fallback_locale')] ?? null)
                    ->addActionLabel(__('shop.product.add_specification'))
                    ->schema([
                        TranslatableInput::make('name', __('shop.product.specification_name'), maxLength: 80),
                        TranslatableInput::make('value', __('shop.product.specification_value'), maxLength: 300),
                    ])
                    ->columnSpanFull(),
                TranslatableInput::make('meta_title', __('shop.fields.meta_title'), required: false, maxLength: 70),
                TranslatableInput::make('meta_description', __('shop.fields.meta_description'), required: false, multiline: true, maxLength: 160),
            ]);
    }

    /**
     * SKUs, barcodes and shop addresses of deleted records stay taken: stock history and old links still refer to them.
     *
     * @param  Builder<ProductVariant|Product>  $query
     * @return Builder<ProductVariant|Product>
     */
    private static function includingDeleted(Builder $query): Builder
    {
        return $query->withTrashed();
    }

    /**
     * @param  array<string, mixed>  $state
     */
    private static function variantLabel(array $state): ?string
    {
        $options = array_filter((array) ($state['options'] ?? []), filled(...));
        $sku = $state['sku'] ?? null;

        if (blank($sku) && $options === []) {
            return null;
        }

        return trim(($sku ?? '').($options !== [] ? ' · '.implode(' / ', $options) : ''));
    }
}

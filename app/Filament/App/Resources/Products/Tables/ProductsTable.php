<?php

namespace App\Filament\App\Resources\Products\Tables;

use App\Enums\TrackingMode;
use App\Filament\App\Support\PrintLabelsAction;
use App\Filament\App\Support\Tenant;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Support\Inventory\Quantity;
use App\Support\Money\MoneyFormatter;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

class ProductsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['variants', 'category', 'brand'])->withSum('stockLevels as available_total', 'available'))
            ->columns([
                ImageColumn::make('image_path')
                    ->label('')
                    ->disk(Product::IMAGE_DISK)
                    ->square()
                    ->imageSize(40)
                    ->visibleFrom('md'),
                TextColumn::make('name')
                    ->label(__('catalog.fields.name'))
                    ->description(fn (Product $record): string => self::skuSummary($record))
                    ->wrap()
                    // Matches names in any language, SKUs, and exact barcodes (so a scanner works in the search box).
                    ->searchable(query: fn (Builder $query, string $search) => $query->where(
                        fn (Builder $query) => $query
                            ->whereTranslationLike('name', $search)
                            ->orWhereHas('variants', fn (Builder $variants) => $variants
                                ->where('sku', 'like', '%'.addcslashes($search, '%_\\').'%')
                                ->orWhere('barcode', $search)),
                    )),
                TextColumn::make('price')
                    ->label(__('catalog.fields.price'))
                    ->state(fn (Product $record): string => self::priceRange($record))
                    ->alignEnd()->visibleFrom('sm'),
                TextColumn::make('available_total')
                    ->label(__('inventory.fields.available'))
                    ->state(fn (Product $record): ?string => $record->track_stock ? Quantity::format($record->getAttribute('available_total') ?? 0) : null)
                    ->placeholder(__('inventory.none'))
                    ->alignEnd()
                    ->sortable()
                    ->visibleFrom('sm'),
                TextColumn::make('category.name')
                    ->label(__('catalog.category'))
                    ->visibleFrom('lg'),
                TextColumn::make('brand.name')
                    ->label(__('catalog.brand'))
                    ->visibleFrom('2xl'),
                TextColumn::make('tracking_mode')
                    ->label(__('catalog.fields.tracking_mode'))
                    ->badge()
                    ->visibleFrom('2xl'),
                IconColumn::make('is_active')
                    ->label(__('catalog.fields.active'))
                    ->boolean()
                    ->visibleFrom('sm'),
                IconColumn::make('is_online')
                    ->label(__('shop.product.is_online_short'))
                    ->boolean()
                    ->visible(Tenant::hasShop(...))
                    ->visibleFrom('2xl'),
            ])
            ->filters([
                SelectFilter::make('category_id')
                    ->label(__('catalog.category'))
                    ->options(fn (): array => Category::options())
                    ->searchable(),
                SelectFilter::make('brand_id')
                    ->label(__('catalog.brand'))
                    ->options(fn (): array => Brand::query()->orderBy('name')->pluck('name', 'id')->all())
                    ->searchable(),
                SelectFilter::make('tracking_mode')
                    ->label(__('catalog.fields.tracking_mode'))
                    ->options(TrackingMode::class),
                TernaryFilter::make('is_active')
                    ->label(__('catalog.fields.active')),
                TernaryFilter::make('is_online')
                    ->label(__('shop.product.is_online'))
                    ->visible(Tenant::hasShop(...)),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    PrintLabelsAction::bulk(),
                    self::shopAction('showOnline', true),
                    self::shopAction('hideOnline', false),
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    /**
     * Put the chosen products in the online shop, or take them out.
     */
    private static function shopAction(string $name, bool $online): BulkAction
    {
        return BulkAction::make($name)
            ->label(__($online ? 'shop.product.show' : 'shop.product.hide'))
            ->icon($online ? Heroicon::OutlinedGlobeAlt : Heroicon::OutlinedEyeSlash)
            ->visible(Tenant::hasShop(...))
            ->authorizeIndividualRecords('update')
            ->deselectRecordsAfterCompletion()
            ->action(function (Collection $records) use ($online): void {
                // One by one, so the shop hears about each.
                $records->each(fn (Model $product) => $product->update(['is_online' => $online]));

                Notification::make()->success()->title(trans_choice($online ? 'shop.product.shown' : 'shop.product.hidden', $records->count()))->send();
            });
    }

    private static function skuSummary(Product $product): string
    {
        $variants = $product->variants;

        return $variants->count() === 1
            ? $variants->first()->sku
            : trans_choice('catalog.variant_count', $variants->count(), ['count' => $variants->count()]);
    }

    private static function priceRange(Product $product): string
    {
        $prices = $product->variants
            ->map(fn (ProductVariant $variant) => $variant->price)
            ->sortBy(fn ($price) => $price->getMinorAmount()->toInt())
            ->values();

        if ($prices->isEmpty()) {
            return '—';
        }

        $low = MoneyFormatter::format($prices->first());
        $high = MoneyFormatter::format($prices->last());

        return $low === $high ? $low : "{$low} – {$high}";
    }
}

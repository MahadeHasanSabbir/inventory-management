<?php

namespace App\Http\Api\Shop;

use App\Http\Api\MoneyData;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\Shop\ShopCatalog;
use App\Services\Shop\ShopQuotes;
use App\Support\Images\ResponsiveImages;
use App\Support\Inventory\Quantity;
use App\Support\Shop\ShopPrice;
use Brick\Math\BigDecimal;
use Brick\Money\Money;
use Illuminate\Support\Str;

/**
 * Products as the shop API writes them (docs/shop-api). Call load() with all
 * products of a response first: stock and pictures are then read at once.
 */
final class ProductData
{
    /**
     * Sellable stock by variant id.
     *
     * @var array<int, BigDecimal>
     */
    private array $stock = [];

    public function __construct(
        public readonly ShopCatalog $catalog,
        private readonly ResponsiveImages $images,
    ) {}

    /**
     * @param  iterable<Product>  $products
     */
    public function load(iterable $products): self
    {
        $products = collect($products);
        $this->stock += $this->catalog->stockOf($products->flatMap(fn (Product $product) => $product->variants->modelKeys()));
        $this->images->load($products->flatMap(fn (Product $product): array => $product->images()));

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function card(Product $product): array
    {
        $byPrice = $product->variants->sortBy(fn (ProductVariant $variant): int => $variant->price->getMinorAmount()->toInt());
        $cheapest = $byPrice->first();

        return [
            'id' => $product->id,
            'slug' => $product->slug,
            'name' => $product->name,
            'brand' => $product->brand === null ? null : ['id' => $product->brand->id, 'name' => $product->brand->name],
            // Only categories the shop shows.
            'category_id' => $this->catalog->categories->path($product->category_id) === [] ? null : $product->category_id,
            'image' => $this->images->data($product->images()[0] ?? null, $product->name),
            'price_from' => $this->price($product, $cheapest?->price),
            'price_to' => $this->price($product, $byPrice->last()?->price),
            'compare_at_from' => $cheapest === null ? null : $this->compareAt($product, $cheapest),
            'in_stock' => $product->variants->contains(fn (ProductVariant $variant): bool => $this->inStock($product, $variant)),
            'is_featured' => $product->is_featured,
            'default_variant_id' => $product->variants->count() === 1 ? $cheapest?->id : null,
            'unit' => $product->unit === null ? null : [
                'code' => $product->unit->code,
                'name' => $product->unit->name,
                'allows_decimal' => $product->unit->allows_decimal,
            ],
        ];
    }

    /**
     * A card with what a list of everything on sale needs (Google and Facebook feeds).
     *
     * @return array<string, mixed>
     */
    public function cardWithDetails(Product $product): array
    {
        return [
            ...$this->card($product),
            'description' => $product->description,
            'images' => array_map(fn (string $path): ?array => $this->images->data($path, $product->name), $product->images()),
            'variants' => $product->variants->map(fn (ProductVariant $variant): array => $this->variant($product, $variant))->values()->all(),
            'category_path' => array_map(fn (Category $category): array => [
                'id' => $category->id, 'slug' => $category->slug, 'name' => $category->name,
            ], $this->catalog->categories->path($product->category_id)),
        ];
    }

    /**
     * @param  iterable<Product>  $related  loaded with load() too
     * @return array<string, mixed>
     */
    public function detail(Product $product, iterable $related): array
    {
        return [
            ...$this->cardWithDetails($product),
            'specifications' => array_map(fn (array $row): array => [
                'name' => self::translated($row['name']),
                'value' => self::translated($row['value']),
            ], $product->specifications ?? []),
            'options' => ShopCatalog::optionValues($product->variants->map(fn (ProductVariant $variant): ?array => $variant->options)),
            'seo' => [
                'title' => $product->meta_title ?? $product->name,
                'description' => $product->meta_description
                    ?? ($product->description === null ? null : Str::limit(Str::before($product->description, "\n"), 160)),
            ],
            'related' => collect($related)->map($this->card(...))->values()->all(),
            'updated_at' => $product->variants->max('updated_at')?->max($product->updated_at)->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function variant(Product $product, ProductVariant $variant): array
    {
        $available = $product->track_stock ? $this->stock[$variant->id] : null;

        return [
            'id' => $variant->id,
            'sku' => $variant->sku,
            'barcode' => $variant->barcode,
            // An object, also when empty.
            'options' => (object) ($variant->options ?? []),
            'price' => $this->price($product, $variant->price),
            'compare_at_price' => $this->compareAt($product, $variant),
            'in_stock' => $this->inStock($product, $variant),
            'available' => $available === null ? null : (string) $available,
            'max_quantity' => (string) BigDecimal::min($available ?? ShopQuotes::MAX_QUANTITY, ShopQuotes::MAX_QUANTITY)->toScale(Quantity::SCALE),
        ];
    }

    private function inStock(Product $product, ProductVariant $variant): bool
    {
        return ! $product->track_stock || $this->stock[$variant->id]->isPositive();
    }

    /**
     * @return array{amount: string, currency: string, formatted: string}|null
     */
    private function price(Product $product, ?Money $net): ?array
    {
        return $net === null ? null : MoneyData::of(ShopPrice::withTax($net, $product->taxRate?->rate));
    }

    /**
     * The crossed-out price, when it is one: above the price now.
     *
     * @return array{amount: string, currency: string, formatted: string}|null
     */
    private function compareAt(Product $product, ProductVariant $variant): ?array
    {
        $before = $variant->compare_at_price;

        return $before !== null && $before->isGreaterThan($variant->price) ? $this->price($product, $before) : null;
    }

    /**
     * @param  array<string, string|null>  $texts  by language
     */
    private static function translated(array $texts): string
    {
        return $texts[app()->getLocale()] ?? $texts[config('app.fallback_locale')] ?? '';
    }
}

<?php

namespace App\Services\Shop;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductSlug;
use App\Models\ProductVariant;
use App\Models\Warehouse;
use App\Services\Inventory\SellableStock;
use App\Support\Money\CurrencyConverter;
use App\Support\Shop\ShopPrice;
use Brick\Math\BigDecimal;
use Brick\Money\Money;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;

/**
 * Finds the products an online shop sells: active, marked for the shop, and
 * with a variant on sale. Prices to filter and sort by include tax, and stock
 * is what the shop's warehouse can sell.
 */
final class ShopCatalog
{
    private const int RELATED = 8;

    public function __construct(
        public readonly ShopCategories $categories,
        private readonly SellableStock $stock,
        private readonly CurrencyConverter $converter,
    ) {}

    /**
     * The warehouse shop orders ship from.
     */
    public function warehouse(): ?Warehouse
    {
        return once(fn (): ?Warehouse => Warehouse::default());
    }

    public function warehouseId(): ?int
    {
        return $this->warehouse()?->id;
    }

    /**
     * What the shop can sell of each variant: nothing without a warehouse.
     *
     * @param  iterable<int>  $variantIds
     * @return array<int, BigDecimal>
     */
    public function stockOf(iterable $variantIds): array
    {
        return $this->stock->totals($variantIds, $this->warehouseId() ?? 0);
    }

    /**
     * @param  (Closure(Builder<covariant Model>): mixed)|null  $variants  what one variant on sale must also meet
     * @return Builder<Product>
     */
    private function products(?Closure $variants = null): Builder
    {
        return Product::query()
            ->where('products.is_active', true)
            ->where('products.is_online', true)
            ->whereHas('variants', fn (Builder $query) => $query->where('product_variants.is_active', true)->when($variants, $variants));
    }

    /**
     * @param  array<string, mixed>  $filters  validated by ListProductsRequest
     * @return LengthAwarePaginator<int, Product>
     */
    public function search(array $filters, string $sort, int $perPage): LengthAwarePaginator
    {
        // One variant must meet all of these: "in size L, under 500, in stock".
        $query = $this->products(fn (Builder $variants) => $this->filterVariants($variants, $filters));

        if (filled($filters['category'] ?? null)) {
            $this->inCategory($query, $this->categories->find((string) $filters['category']));
        }

        if (filled($filters['search'] ?? null)) {
            $query->where(fn (Builder $query) => $query
                ->whereTranslationLike('name', $filters['search'])
                ->orWhereHas('variants', fn (Builder $variants) => $variants
                    ->where('is_active', true)
                    ->tap(fn (Builder $variants) => ProductVariant::whereCode($variants, $filters['search']))));
        }

        if (filled($filters['brand'] ?? null)) {
            $query->whereIn('brand_id', self::list($filters['brand']));
        }

        if (filled($filters['ids'] ?? null)) {
            $query->whereIn('products.id', self::list($filters['ids']));
        }

        if (! empty($filters['featured'])) {
            $query->where('is_featured', true);
        }

        if (filled($filters['updated_since'] ?? null)) {
            $since = Carbon::parse($filters['updated_since'])->utc();
            $query->where(fn (Builder $query) => $query
                ->where('products.updated_at', '>=', $since)
                ->orWhereHas('variants', fn (Builder $variants) => $variants
                    ->withoutGlobalScope(SoftDeletingScope::class)
                    ->where('updated_at', '>=', $since)));
        }

        $this->sort($query, $sort);

        return $query->with(self::relations())->paginate($perPage)->withQueryString();
    }

    public function find(string $slug): ?Product
    {
        return $this->products()->with(self::relations())->where('slug', $slug)->first();
    }

    /**
     * Where a product that used to have this address is now.
     */
    public function movedTo(string $slug): ?string
    {
        $productId = ProductSlug::query()->where('slug', $slug)->value('product_id');

        return $productId === null ? null : $this->products()->whereKey($productId)->value('slug');
    }

    /**
     * Others from the same category, featured ones first.
     *
     * @return Collection<int, Product>
     */
    public function related(Product $product): Collection
    {
        return $product->category_id === null
            ? new Collection
            : $this->products()
                ->with(self::relations())
                ->where('category_id', $product->category_id)
                ->whereKeyNot($product->id)
                ->orderByDesc('is_featured')
                ->orderByDesc('id')
                ->limit(self::RELATED)
                ->get();
    }

    /**
     * Products per category, not counting subcategories.
     *
     * @return array<int, int>
     */
    public function countsByCategory(): array
    {
        return $this->products()
            ->whereNotNull('category_id')
            ->groupBy('category_id')
            ->selectRaw('category_id, COUNT(*) AS total')
            ->toBase()
            ->pluck('total', 'category_id')
            ->map(fn (mixed $total): int => (int) $total)
            ->all();
    }

    /**
     * What the products of a category (or all of them) can be filtered by.
     *
     * @return array{brands: list<array{id: int, name: string, count: int}>, price: array{min: Money, max: Money}|null, options: list<array{name: string, values: list<string>}>}
     */
    public function facets(?Category $category): array
    {
        $products = fn (): Builder => $category === null ? $this->products() : $this->inCategory($this->products(), $category);

        $brands = $products()
            ->join('brands', 'brands.id', '=', 'products.brand_id')
            ->groupBy('brands.id', 'brands.name')
            ->orderBy('brands.name')
            ->selectRaw('brands.id, brands.name, COUNT(*) AS total')
            ->toBase()
            ->get()
            ->map(fn (object $brand): array => ['id' => (int) $brand->id, 'name' => $brand->name, 'count' => (int) $brand->total])
            ->all();

        $variants = fn (): Builder => ProductVariant::query()
            ->join('products', 'products.id', '=', 'product_variants.product_id')
            ->where('product_variants.is_active', true)
            ->whereIn('product_variants.product_id', $products()->select('products.id'));

        $price = ShopPrice::sql('product_variants.price');
        $range = $variants()->selectRaw("MIN({$price}) AS low, MAX({$price}) AS high")->toBase()->first();

        return [
            'brands' => array_values($brands),
            'price' => $range?->low === null ? null : ['min' => $this->money((int) $range->low), 'max' => $this->money((int) $range->high)],
            'options' => self::optionValues(
                $variants()->whereNotNull('product_variants.options')
                    ->orderByRaw('MIN(product_variants.id)')
                    ->groupBy('product_variants.options')
                    ->toBase()
                    ->pluck('product_variants.options')
                    ->map(fn (string $options): array => json_decode($options, true)),
            ),
        ];
    }

    /**
     * Option names with their values, in the order they first come up.
     *
     * @param  iterable<array<string, string>|null>  $options
     * @return list<array{name: string, values: list<string>}>
     */
    public static function optionValues(iterable $options): array
    {
        $values = [];

        foreach ($options as $variant) {
            foreach ($variant ?? [] as $name => $value) {
                $values[$name][$value] = (string) $value;
            }
        }

        return array_map(
            fn (int|string $name, array $values): array => ['name' => (string) $name, 'values' => array_values($values)],
            array_keys($values),
            $values,
        );
    }

    /**
     * @param  Builder<Product>  $query
     * @return Builder<Product>
     */
    private function inCategory(Builder $query, ?Category $category): Builder
    {
        return $query->whereIn('products.category_id', $category === null ? [] : $this->categories->withDescendants($category));
    }

    /**
     * @param  Builder<covariant Model>  $variants  of an outer products query
     * @param  array<string, mixed>  $filters
     */
    private function filterVariants(Builder $variants, array $filters): void
    {
        $price = ShopPrice::sql('product_variants.price');

        if (filled($filters['price_min'] ?? null)) {
            $variants->whereRaw("{$price} >= ?", [$this->minor((string) $filters['price_min'])]);
        }

        if (filled($filters['price_max'] ?? null)) {
            $variants->whereRaw("{$price} <= ?", [$this->minor((string) $filters['price_max'])]);
        }

        if (! empty($filters['on_sale'])) {
            $variants->whereColumn('product_variants.compare_at_price', '>', 'product_variants.price');
        }

        if (! empty($filters['in_stock'])) {
            $variants->where(fn (Builder $variants) => $variants
                ->where('products.track_stock', false)
                ->orWhereIn('product_variants.id', $this->stock->levels($this->warehouseId() ?? 0)
                    ->where('stock_levels.available', '>', 0)
                    ->select('stock_levels.product_variant_id')));
        }

        foreach ($filters['option'] ?? [] as $name => $values) {
            $values = self::list($values);
            $variants->whereRaw(
                'JSON_UNQUOTE(JSON_EXTRACT(product_variants.options, ?)) IN ('.implode(', ', array_fill(0, max(1, count($values)), '?')).')',
                // The name as a quoted key: $."Size".
                ['$.'.json_encode((string) $name, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), ...($values ?: [null])],
            );
        }
    }

    /**
     * @param  Builder<Product>  $query
     */
    private function sort(Builder $query, string $sort): void
    {
        if ($sort === 'price' || $sort === '-price') {
            $query->orderByRaw(
                '(SELECT MIN('.ShopPrice::sql('product_variants.price').') FROM product_variants WHERE product_variants.product_id = products.id AND product_variants.is_active = 1 AND product_variants.deleted_at IS NULL) '
                .($sort === 'price' ? 'ASC' : 'DESC'),
            );
        }

        if ($sort === 'name') {
            $query->orderByRaw(
                'COALESCE(JSON_UNQUOTE(JSON_EXTRACT(products.name, ?)), JSON_UNQUOTE(JSON_EXTRACT(products.name, ?)))',
                ['$."'.app()->getLocale().'"', '$."'.config('app.fallback_locale').'"'],
            );
        }

        $query->orderByDesc('products.id');
    }

    /**
     * @return array<int|string, mixed>
     */
    private static function relations(): array
    {
        return ['brand', 'unit', 'taxRate', 'variants' => fn ($variants) => $variants->where('is_active', true)->orderBy('id')];
    }

    private function minor(string $amount): int
    {
        return Money::of($amount, $this->converter->baseCurrency())->getMinorAmount()->toInt();
    }

    private function money(int $minor): Money
    {
        return Money::ofMinor($minor, $this->converter->baseCurrency());
    }

    /**
     * @return list<string>
     */
    private static function list(string $value): array
    {
        return array_values(array_filter(explode(',', $value), filled(...)));
    }
}

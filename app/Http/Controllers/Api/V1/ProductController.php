<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Api\ApiExamples;
use App\Http\Api\AvailabilityData;
use App\Http\Api\DisplayCurrency;
use App\Http\Api\EagerLoad;
use App\Http\Api\Includes;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\ProductResource;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Carbon;
use Knuckles\Scribe\Attributes\Group;
use Knuckles\Scribe\Attributes\QueryParam;
use Knuckles\Scribe\Attributes\Response;
use Knuckles\Scribe\Attributes\UrlParam;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\AllowedInclude;
use Spatie\QueryBuilder\QueryBuilder;

#[Group('Catalog')]
class ProductController extends Controller
{
    private const array EXAMPLE = [
        'id' => ApiExamples::PRODUCT_ID,
        'name' => 'Black Tea',
        'description' => null,
        'category_id' => ApiExamples::CATEGORY_ID,
        'brand' => 'Demo Foods',
        'unit' => 'pcs',
        'tax_rate' => '15.0000',
        'tracking_mode' => 'none',
        'track_stock' => true,
        'is_active' => true,
        'image_url' => null,
        'variants' => [[
            'id' => ApiExamples::VARIANT_ID,
            'product_id' => ApiExamples::PRODUCT_ID,
            'sku' => ApiExamples::VARIANT_SKU,
            'barcode' => '2000000000022',
            'options' => ['Size' => '200 g'],
            'name' => 'Black Tea · 200 g',
            'price' => ['amount' => '0.98', 'currency' => 'USD', 'formatted' => '$0.98'],
            'is_active' => true,
            'availability' => ['total' => '21.000', 'warehouses' => [['id' => 1, 'code' => 'MAIN', 'name' => 'Main warehouse', 'available' => '21.000']]],
        ]],
        'created_at' => '2026-12-01T08:00:00+00:00',
        'updated_at' => '2026-12-09T10:30:00+00:00',
    ];

    /**
     * List products
     *
     * Products that are not deleted, 25 per page by default. Prices exclude tax and are in the
     * company's base currency unless `currency` asks for another one (converted at today's rate).
     */
    #[QueryParam('filter[search]', 'string', 'Part of the name (any language) or SKU, or an exact barcode.', required: false, example: 'tea')]
    #[QueryParam('filter[category]', 'integer', 'Category id.', required: false, example: ApiExamples::CATEGORY_ID)]
    #[QueryParam('filter[brand]', 'integer', 'Brand id.', required: false, example: ApiExamples::BRAND_ID)]
    #[QueryParam('filter[is_active]', 'boolean', 'Only active (1) or inactive (0) products.', required: false, example: 1)]
    #[QueryParam('filter[sku]', 'string', 'Products with a variant having one of these SKUs (comma separated).', required: false, example: ApiExamples::VARIANT_SKU.','.ApiExamples::OTHER_SKU)]
    #[QueryParam('filter[updated_since]', 'string', 'Changed (product or a variant) at or after this ISO 8601 time, for syncing.', required: false, example: '2026-12-01T00:00:00Z')]
    #[QueryParam('include', 'string', 'Comma separated: `variants`, `availability` (implies variants), `translations`.', required: false, example: 'variants,availability')]
    #[QueryParam('sort', 'string', '`id`, `created_at` or `updated_at`; prefix with `-` for descending.', required: false, example: '-updated_at')]
    #[QueryParam('currency', 'string', 'ISO currency code for prices.', required: false, example: 'USD')]
    #[QueryParam('locale', 'string', '`en` or `bn`.', required: false, example: 'en')]
    #[QueryParam('per_page', 'integer', '1 to 100.', required: false, example: 25)]
    #[Response(['data' => [self::EXAMPLE], 'links' => ['first' => '…', 'last' => null, 'prev' => null, 'next' => '…'], 'meta' => ['current_page' => 1, 'per_page' => 25]])]
    public function index(Request $request): AnonymousResourceCollection
    {
        // The query string (documented by the #[QueryParam]s above).
        validator($request->query(), [
            'per_page' => ['nullable', 'integer', 'between:1,100'],
            'filter.updated_since' => ['nullable', 'date'],
            'filter.search' => ['nullable', 'string', 'max:100'],
        ])->validate();

        DisplayCurrency::resolve($request);

        $products = $this->query($request, Product::query())
            ->allowedFilters(
                AllowedFilter::exact('category', 'category_id'),
                AllowedFilter::exact('brand', 'brand_id'),
                AllowedFilter::exact('is_active'),
                AllowedFilter::callback('search', function (Builder $query, mixed $value): void {
                    $search = is_array($value) ? implode(',', $value) : (string) $value;
                    $query->where(fn (Builder $query) => $query
                        ->whereTranslationLike('name', $search)
                        ->orWhereHas('variants', fn (Builder $variants) => ProductVariant::whereMatching($variants, $search)));
                }),
                AllowedFilter::callback('sku', fn (Builder $query, mixed $value) => $query
                    ->whereHas('variants', fn (Builder $variants) => $variants->whereIn('sku', (array) $value))),
                AllowedFilter::callback('updated_since', function (Builder $query, mixed $value): void {
                    $since = Carbon::parse((string) $value)->utc();
                    $query->where(fn (Builder $query) => $query
                        ->where('products.updated_at', '>=', $since)
                        ->orWhereHas('variants', fn (Builder $variants) => $variants
                            // Removed variants count too: the shop must drop them.
                            ->withoutGlobalScope(SoftDeletingScope::class)
                            ->where('updated_at', '>=', $since)));
                }),
            )
            ->allowedSorts('id', 'created_at', 'updated_at')
            ->defaultSort('id')
            ->paginate($request->integer('per_page', 25) ?: 25)
            ->withQueryString();

        $this->loadAvailability($request, $products->getCollection());

        return ProductResource::collection($products);
    }

    /**
     * Get a product
     *
     * One product with its variants.
     */
    #[UrlParam('id', 'integer', 'The product id.', example: ''.ApiExamples::PRODUCT_ID)]
    #[QueryParam('include', 'string', 'Comma separated: `availability`, `translations`.', required: false, example: 'availability')]
    #[QueryParam('currency', 'string', 'ISO currency code for prices.', required: false, example: 'USD')]
    #[Response(['data' => self::EXAMPLE])]
    #[Response(['error' => ['code' => 'not_found', 'message' => 'Not found.']], 404)]
    public function show(Request $request, Product $product): ProductResource
    {
        DisplayCurrency::resolve($request);

        $product = $this->query($request, Product::query()->whereKey($product->id))->firstOrFail();
        $product->loadMissing('variants');

        $this->loadAvailability($request, collect([$product]));

        return new ProductResource($product);
    }

    /**
     * @param  Builder<Product>  $query
     * @return QueryBuilder<Product>
     */
    private function query(Request $request, Builder $query): QueryBuilder
    {
        return QueryBuilder::for($query->with(['brand', 'unit', 'taxRate']), $request)
            ->allowedIncludes(
                AllowedInclude::relationship('variants'),
                AllowedInclude::custom('availability', new EagerLoad(['variants'])),
                AllowedInclude::custom('translations', new EagerLoad),
            );
    }

    /**
     * @param  iterable<Product>  $products
     */
    private function loadAvailability(Request $request, iterable $products): void
    {
        if (! Includes::has($request, 'availability')) {
            return;
        }

        $variantIds = collect($products)->flatMap(fn (Product $product) => $product->variants->modelKeys());

        AvailabilityData::load($request, $variantIds);
    }
}

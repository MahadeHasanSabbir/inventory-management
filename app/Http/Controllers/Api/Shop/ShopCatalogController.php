<?php

namespace App\Http\Controllers\Api\Shop;

use App\Http\Api\ApiExamples;
use App\Http\Api\ApiException;
use App\Http\Api\MoneyData;
use App\Http\Api\Shop\ProductData;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Shop\ListProductsRequest;
use App\Models\Category;
use App\Services\Shop\ShopCatalog;
use App\Support\Images\ResponsiveImages;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;
use Knuckles\Scribe\Attributes\Group;
use Knuckles\Scribe\Attributes\QueryParam;
use Knuckles\Scribe\Attributes\Response;
use Knuckles\Scribe\Attributes\ResponseFromFile;
use Knuckles\Scribe\Attributes\UrlParam;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * What an online shop shows. Contract: docs/shop-api/README.md.
 */
#[Group('Online shop', 'Everything an online shop needs, managed under **Online shop** in the app: what it shows, its cart, orders, payments and tracking. Reading needs the `shop:read` ability, placing and paying orders `shop:write`. **Prices include tax here**, and the shop never sends one. Every endpoint answers 404 (`shop_closed`) while the shop is switched off. The full contract is `docs/shop-api/README.md` in the source code.')]
#[QueryParam('locale', 'string', 'Language of the texts: `en` or `bn`.', required: false, example: 'en')]
class ShopCatalogController extends Controller
{
    private const int PER_PAGE = 24;

    private readonly ShopCatalog $catalog;

    public function __construct(private readonly ProductData $data)
    {
        // The same one, so the categories and the warehouse are read once.
        $this->catalog = $data->catalog;
    }

    /**
     * Shop categories
     *
     * Categories with products, parents before children.
     */
    #[ResponseFromFile('docs/shop-api/fixtures/en/categories.json')]
    public function categories(ResponsiveImages $images): JsonResponse
    {
        $categories = $this->catalog->categories;
        $counts = $this->catalog->countsByCategory();
        $images->load(array_map(fn (Category $category): ?string => $category->image_path, $categories->all()));

        $shown = collect($categories->all())
            ->map(fn (Category $category): array => [
                'id' => $category->id,
                'parent_id' => $category->parent_id,
                'slug' => $category->slug,
                'name' => $category->name,
                'image' => $images->data($category->image_path, $category->name),
                'layout' => $categories->layout($category)->value,
                'position' => $category->position,
                'product_count' => array_sum(array_intersect_key($counts, array_flip($categories->withDescendants($category)))),
            ])
            ->where('product_count', '>', 0);

        return response()->json(['data' => $shown->values()]);
    }

    /**
     * Shop products
     *
     * Product cards, 24 per page, newest first. `include=details` adds each product's description, pictures, variants and category path.
     */
    #[QueryParam('filter[search]', 'string', 'Part of the name (any language) or SKU.', required: false, example: 'tea')]
    #[QueryParam('filter[category]', 'string', 'Category id or slug; includes its subcategories.', required: false, example: ApiExamples::SHOP_CATEGORY)]
    #[QueryParam('filter[brand]', 'string', 'Brand ids, comma separated.', required: false, example: 'No-example')]
    #[QueryParam('filter[ids]', 'string', 'Product ids, comma separated.', required: false, example: 'No-example')]
    #[QueryParam('filter[price_min]', 'number', 'Tax included.', required: false, example: 'No-example')]
    #[QueryParam('filter[price_max]', 'number', 'Tax included.', required: false, example: 500)]
    #[QueryParam('filter[in_stock]', 'boolean', 'Only products in stock.', required: false, example: 1)]
    #[QueryParam('filter[featured]', 'boolean', 'Only featured products.', required: false, example: 'No-example')]
    #[QueryParam('filter[on_sale]', 'boolean', 'Only products with a crossed-out price.', required: false, example: 'No-example')]
    #[QueryParam('filter[updated_since]', 'string', 'Changed at or after this ISO 8601 time.', required: false, example: 'No-example')]
    #[QueryParam('filter[option][Size]', 'string', 'Values of an option (here Size), comma separated: `M,L`.', required: false, example: 'No-example')]
    #[QueryParam('sort', 'string', '`newest` (default), `price`, `-price` or `name`.', required: false, example: 'price')]
    #[QueryParam('include', 'string', '`details` adds each product’s description, pictures, variants and category path, for product feeds.', required: false, example: 'No-example')]
    #[QueryParam('page', 'integer', '', required: false, example: 1)]
    #[QueryParam('per_page', 'integer', '1 to 100; 24 when left out.', required: false, example: 24)]
    #[ResponseFromFile('docs/shop-api/fixtures/en/products.json')]
    public function products(ListProductsRequest $request): AnonymousResourceCollection
    {
        $products = $this->catalog->search(
            $request->filters(),
            $request->validated('sort') ?? ListProductsRequest::SORTS[0],
            (int) ($request->validated('per_page') ?? self::PER_PAGE),
        );
        $this->data->load($products->items());

        return JsonResource::collection($products->through($request->validated('include') === 'details' ? $this->data->cardWithDetails(...) : $this->data->card(...)));
    }

    /**
     * Shop product
     *
     * One product by its slug. A slug the product no longer has answers 404 with code `moved` and the new `slug`.
     */
    #[UrlParam('slug', 'string', 'The product’s slug.', example: ApiExamples::SHOP_PRODUCT)]
    #[ResponseFromFile('docs/shop-api/fixtures/en/products/black-tea.json')]
    #[Response(['error' => ['code' => 'moved', 'message' => 'This product has a new address.', 'slug' => 'black-tea']], 404, 'The product has a new slug')]
    public function product(string $slug): JsonResponse
    {
        $product = $this->catalog->find($slug);

        if ($product === null) {
            $moved = $this->catalog->movedTo($slug) ?? throw new NotFoundHttpException;

            throw new ApiException(404, 'moved', __('api.errors.moved'), ['slug' => $moved]);
        }

        $related = $this->catalog->related($product);
        $this->data->load([$product, ...$related]);

        return response()->json(['data' => $this->data->detail($product, $related)]);
    }

    /**
     * Shop filters
     *
     * Brands, price range and options of a category's products (all products without `category`).
     */
    #[QueryParam('category', 'string', 'Category id or slug.', required: false, example: ApiExamples::SHOP_CATEGORY)]
    #[ResponseFromFile('docs/shop-api/fixtures/en/filters.json')]
    public function filters(Request $request): JsonResponse
    {
        // Query parameters
        $query = $request->validate(['category' => ['nullable', 'string', 'max:160']]);
        $wanted = $query['category'] ?? '';
        $category = $wanted === '' ? null : ($this->catalog->categories->find($wanted) ?? throw new NotFoundHttpException);
        $facets = $this->catalog->facets($category);

        return response()->json(['data' => [
            ...$facets,
            'price' => $facets['price'] === null ? null : array_map(MoneyData::of(...), $facets['price']),
        ]]);
    }
}

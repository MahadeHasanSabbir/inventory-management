<?php

namespace App\Http\Controllers\Api\Shop;

use App\Enums\ShopPageType;
use App\Http\Api\ApiException;
use App\Http\Api\Shop\PageData;
use App\Http\Api\Shop\QuoteData;
use App\Http\Api\Shop\StorefrontData;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Shop\QuoteRequest;
use App\Models\ShopPage;
use App\Models\Storefront;
use App\Services\Shop\ShopQuotes;
use App\Support\Tenancy\CurrentCompany;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Validation\Rule;
use Knuckles\Scribe\Attributes\Group;
use Knuckles\Scribe\Attributes\QueryParam;
use Knuckles\Scribe\Attributes\Response;
use Knuckles\Scribe\Attributes\ResponseFromFile;
use Knuckles\Scribe\Attributes\UrlParam;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The shop around its catalog, and the cart. Contract: docs/shop-api/README.md.
 */
#[Group('Online shop')]
#[QueryParam('locale', 'string', 'Language of the texts: `en` or `bn`.', required: false, example: 'en')]
class ShopController extends Controller
{
    private const int PER_PAGE = 24;

    /**
     * The shop
     *
     * Name, colours, contact, banners, delivery areas and payment methods.
     */
    #[ResponseFromFile('docs/shop-api/fixtures/en/shop.json')]
    #[Response(['error' => ['code' => 'shop_closed', 'message' => 'The shop is closed for now.']], 404, 'The shop is switched off')]
    public function show(CurrentCompany $current, StorefrontData $data): JsonResponse
    {
        $shop = Storefront::current() ?? throw new ApiException(404, 'shop_closed', __('api.errors.shop_closed'));

        return response()->json(['data' => $data->of($shop, $current->require())]);
    }

    /**
     * Shop pages
     *
     * Published pages and posts, newest first.
     */
    #[QueryParam('type', 'string', '`page`, `post` or `landing`.', required: false, example: 'post')]
    #[QueryParam('page', 'integer', '', required: false, example: 1)]
    #[QueryParam('per_page', 'integer', '1 to 100; 24 when left out.', required: false, example: 24)]
    #[ResponseFromFile('docs/shop-api/fixtures/en/pages.json')]
    public function pages(Request $request, PageData $data): AnonymousResourceCollection
    {
        // Query parameters
        $query = $request->validate([
            'type' => ['nullable', Rule::enum(ShopPageType::class)],
            'page' => ['nullable', 'integer', 'between:1,100000'],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ]);

        $pages = ShopPage::query()
            ->published()
            ->when($query['type'] ?? null, fn ($pages, string $type) => $pages->where('type', $type))
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            // Without their texts, which can be long.
            ->paginate((int) ($query['per_page'] ?? self::PER_PAGE), ['id', 'type', 'slug', 'title', 'excerpt', 'image_path', 'published_at'])
            ->withQueryString();
        $data->load($pages->items());

        return JsonResource::collection($pages->through($data->card(...)));
    }

    /**
     * Shop page
     *
     * One page by its slug, with its text as safe HTML.
     */
    #[UrlParam('slug', 'string', 'The page’s slug.', example: 'about-us')]
    #[ResponseFromFile('docs/shop-api/fixtures/en/pages/about-us.json')]
    public function page(string $slug, PageData $data): JsonResponse
    {
        $page = ShopPage::query()->published()->where('slug', $slug)->first() ?? throw new NotFoundHttpException;

        return response()->json(['data' => $data->detail($page)]);
    }

    /**
     * Price a cart
     *
     * What the cart costs now, and what is wrong with it. Reserves nothing.
     */
    #[ResponseFromFile('docs/shop-api/fixtures/en/quote.json')]
    #[Response(['error' => ['code' => 'zone_unavailable', 'message' => 'We do not deliver there right now.']], 422, 'Not a delivery area of the shop')]
    public function quote(QuoteRequest $request, ShopQuotes $quotes, QuoteData $data): JsonResponse
    {
        return response()->json(['data' => $data->of($request->quote($quotes))]);
    }
}

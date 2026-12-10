<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Sales\CancelSalesOrder;
use App\Actions\Sales\PlaceApiOrder;
use App\Enums\SalesChannel;
use App\Http\Api\ApiException;
use App\Http\Api\EagerLoad;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreOrderRequest;
use App\Http\Resources\V1\SalesOrderResource;
use App\Models\SalesOrder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Knuckles\Scribe\Attributes\Group;
use Knuckles\Scribe\Attributes\Header;
use Knuckles\Scribe\Attributes\QueryParam;
use Knuckles\Scribe\Attributes\Response;
use Knuckles\Scribe\Attributes\UrlParam;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\AllowedInclude;
use Spatie\QueryBuilder\QueryBuilder;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

#[Group('Orders', 'Orders placed through the API. Reading needs `orders:read`, placing and cancelling `orders:write`. Orders made in the panel or at a till are not visible here.')]
class OrderController extends Controller
{
    private const array RELATIONS = ['customer', 'warehouse', 'items.variant.product'];

    private const array EXAMPLE = [
        'id' => 501,
        'number' => 'SO-000501',
        'external_ref' => 'WEB-10042',
        'channel' => 'api',
        'status' => 'confirmed',
        'payment_status' => 'unpaid',
        'ordered_on' => '2026-12-10',
        'currency' => 'USD',
        'exchange_rate' => '1.0000000000',
        'customer' => ['id' => 7, 'code' => 'SHOP-881', 'name' => 'Rahim Store'],
        'warehouse' => ['id' => 1, 'code' => 'MAIN'],
        'customer_reference' => null,
        'note' => 'Gift wrap',
        'subtotal' => ['amount' => '9.00', 'currency' => 'USD', 'formatted' => '$9.00'],
        'discount_total' => ['amount' => '0.00', 'currency' => 'USD', 'formatted' => '$0.00'],
        'tax_total' => ['amount' => '0.45', 'currency' => 'USD', 'formatted' => '$0.45'],
        'total' => ['amount' => '9.45', 'currency' => 'USD', 'formatted' => '$9.45'],
        'paid_total' => ['amount' => '0.00', 'currency' => 'USD', 'formatted' => '$0.00'],
        'returned_total' => ['amount' => '0.00', 'currency' => 'USD', 'formatted' => '$0.00'],
        'balance' => ['amount' => '9.45', 'currency' => 'USD', 'formatted' => '$9.45'],
        'items' => [[
            'id' => 900, 'variant_id' => 31, 'sku' => 'TEA-100', 'name' => 'Green Tea 100g',
            'quantity' => '2.000', 'returned_quantity' => '0.000', 'unit_price' => '4.500000',
            'discount_rate' => '0.0000', 'tax_rate' => '5.0000',
            'line_total' => ['amount' => '9.00', 'currency' => 'USD', 'formatted' => '$9.00'],
        ]],
        'confirmed_at' => '2026-12-10T09:15:02+00:00',
        'fulfilled_at' => null,
        'cancelled_at' => null,
        'created_at' => '2026-12-10T09:15:02+00:00',
        'updated_at' => '2026-12-10T09:15:02+00:00',
    ];

    /**
     * List orders
     *
     * Newest first, 25 per page by default.
     */
    #[QueryParam('filter[external_ref]', 'string', 'Orders with this id from your shop.', required: false, example: 'WEB-10042')]
    #[QueryParam('filter[status]', 'string', '`confirmed`, `fulfilled`, `completed` or `cancelled` (comma separated for several).', required: false, example: 'confirmed')]
    #[QueryParam('include', 'string', '`items` to add the lines.', required: false, example: 'items')]
    #[QueryParam('sort', 'string', '`id`, `created_at` or `updated_at`; prefix with `-` for descending.', required: false, example: '-updated_at')]
    #[QueryParam('per_page', 'integer', '1 to 100.', required: false, example: 25)]
    #[Response(['data' => [self::EXAMPLE], 'links' => ['first' => '…', 'last' => null, 'prev' => null, 'next' => null], 'meta' => ['current_page' => 1, 'per_page' => 25]])]
    public function index(Request $request): AnonymousResourceCollection
    {
        // The query string (documented by the #[QueryParam]s above).
        validator($request->query(), ['per_page' => ['nullable', 'integer', 'between:1,100']])->validate();

        $orders = QueryBuilder::for(SalesOrder::query()->fromApi()->with(['customer', 'warehouse']), $request)
            ->allowedFilters(
                AllowedFilter::exact('external_ref'),
                AllowedFilter::exact('status'),
            )
            ->allowedIncludes(AllowedInclude::custom('items', new EagerLoad(['items.variant.product'])))
            ->allowedSorts('id', 'created_at', 'updated_at')
            ->defaultSort('-id')
            ->paginate($request->integer('per_page', 25) ?: 25)
            ->withQueryString();

        return SalesOrderResource::collection($orders);
    }

    /**
     * Place an order
     *
     * Creates the order and reserves its stock at once (lots first-expiry-first-out); it comes
     * back `confirmed`. If any line is short, nothing is created (422 with code `insufficient`).
     *
     * Send an `Idempotency-Key` header, unique per order (a UUID is ideal). Repeating a request
     * with the same key and body returns the order already made (200 instead of 201, with the
     * `Idempotent-Replayed: true` header); the same key with a different body is refused (409).
     */
    #[Header('Idempotency-Key', '3f1c2a9e-8b2d-4d61-a9c4-0b9e5f6d7a10')]
    #[Response(['data' => self::EXAMPLE], 201)]
    #[Response(['error' => ['code' => 'insufficient', 'message' => 'Not enough Green Tea 100g at Main warehouse: 1 available, 2 needed.']], 422, 'Not enough stock')]
    #[Response(['error' => ['code' => 'idempotency_key_reused', 'message' => 'This Idempotency-Key was already used for a different order.']], 409, 'Key reused')]
    public function store(StoreOrderRequest $request, PlaceApiOrder $place): JsonResponse
    {
        $key = trim((string) $request->header('Idempotency-Key'));

        if ($key === '' || strlen($key) > 100) {
            throw ApiException::badRequest('idempotency_key_missing', __('api.errors.idempotency_key_missing'));
        }

        [$order, $created] = $place($request->order(), $key);

        return (new SalesOrderResource($order->load(self::RELATIONS)))
            ->response()
            ->setStatusCode($created ? 201 : 200)
            ->withHeaders($created ? [] : ['Idempotent-Replayed' => 'true']);
    }

    /**
     * Get an order
     */
    #[UrlParam('id', 'integer', 'The order id.', example: '501')]
    #[Response(['data' => self::EXAMPLE])]
    public function show(SalesOrder $order): SalesOrderResource
    {
        return new SalesOrderResource($this->apiOrder($order)->load(self::RELATIONS));
    }

    /**
     * Cancel an order
     *
     * Lets go of its reserved stock. Only orders not yet shipped (`confirmed`) can be cancelled,
     * and not while money taken for them is still to be refunded.
     */
    #[UrlParam('order_id', 'integer', 'The order id.', example: '501')]
    #[Response(['data' => ['status' => 'cancelled', '…' => '…']])]
    #[Response(['error' => ['code' => 'cannot_cancel', 'message' => 'Only drafts and confirmed orders can be cancelled.']], 422)]
    public function cancel(SalesOrder $order, CancelSalesOrder $cancel): SalesOrderResource
    {
        $cancel($this->apiOrder($order), null);

        return new SalesOrderResource($order->refresh()->load(self::RELATIONS));
    }

    /**
     * Tokens see only orders placed through the API.
     */
    private function apiOrder(SalesOrder $order): SalesOrder
    {
        return $order->channel === SalesChannel::Api ? $order : throw new NotFoundHttpException;
    }
}

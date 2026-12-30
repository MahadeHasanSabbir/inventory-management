<?php

namespace App\Http\Controllers\Api\Shop;

use App\Actions\Sales\PlaceShopOrder;
use App\Http\Api\ApiExamples;
use App\Http\Api\ApiException;
use App\Http\Api\IdempotencyKey;
use App\Http\Api\Shop\OrderData;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Shop\ShopOrderRequest;
use App\Models\SalesOrder;
use App\Rules\OnShopAddress;
use App\Services\Shop\ShopPayments;
use App\Support\Shop\BdPhone;
use App\Support\Tenancy\CurrentCompany;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Knuckles\Scribe\Attributes\BodyParam;
use Knuckles\Scribe\Attributes\Group;
use Knuckles\Scribe\Attributes\Header;
use Knuckles\Scribe\Attributes\QueryParam;
use Knuckles\Scribe\Attributes\Response;
use Knuckles\Scribe\Attributes\ResponseFromFile;
use Knuckles\Scribe\Attributes\UrlParam;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Orders of the online shop: placing, paying and tracking. Contract:
 * docs/shop-api/README.md.
 */
#[Group('Online shop')]
#[QueryParam('locale', 'string', 'Language of the texts: `en` or `bn`.', required: false, example: 'en')]
class ShopOrderController extends Controller
{
    /** Wrong order numbers for one phone number in ten minutes. Numbers follow each other, so they could be tried. */
    private const int WRONG_NUMBERS = 10;

    public function __construct(private readonly OrderData $data) {}

    /**
     * Place a shop order
     *
     * Prices the cart again and reserves its stock. If anything is short, nothing
     * is ordered. Safe to retry with the same `Idempotency-Key`: that gives the order already placed (200 instead of 201).
     */
    #[Header('Idempotency-Key', ApiExamples::SHOP_IDEMPOTENCY_KEY)]
    #[ResponseFromFile('docs/shop-api/fixtures/en/order-cod.json', 201)]
    #[Response(['error' => ['code' => 'price_changed', 'message' => 'The total has changed. Check it and order again.', 'quote' => ['…' => 'as in Price a cart']]], 422, 'The total is no longer the one the customer saw')]
    #[Response(['error' => ['code' => 'insufficient', 'message' => 'Not enough Black Tea · 200 g at Main warehouse: 1 available, 2 needed.']], 422, 'Not enough stock')]
    public function store(ShopOrderRequest $request, PlaceShopOrder $place): JsonResponse
    {
        try {
            [$order, $created] = $place($request->order(), IdempotencyKey::of($request));
        } catch (LockTimeoutException) {
            // Not a refusal: the shop must repeat it with the same key.
            throw new ApiException(503, 'server_error', __('api.errors.server_error'));
        }

        return $this->answer($order)
            ->setStatusCode($created ? 201 : 200)
            ->withHeaders($created ? [] : ['Idempotent-Replayed' => 'true']);
    }

    /**
     * Get a shop order
     */
    #[UrlParam('id', 'integer', 'The order id.', example: ''.ApiExamples::SHOP_ORDER_ID)]
    #[ResponseFromFile('docs/shop-api/fixtures/en/order-shipped.json')]
    public function show(int $id): JsonResponse
    {
        return $this->answer($this->order($id));
    }

    /**
     * Track a shop order
     *
     * By its number and the phone number it was placed with.
     */
    #[BodyParam('number', 'string', 'The order number.', example: ApiExamples::SHOP_ORDER_NUMBER)]
    #[BodyParam('phone', 'string', 'The phone number given with the order.', example: ApiExamples::SHOP_PHONE)]
    #[BodyParam('visitor', 'string', 'An opaque key for the visitor asking (never an address or a name), so that wrong tries of others don\'t count against them.', required: false, example: 'v1_8c1f0a7d52')]
    #[ResponseFromFile('docs/shop-api/fixtures/en/order-shipped.json')]
    #[Response(['error' => ['code' => 'not_found', 'message' => 'Not found.']], 404, 'The number or the phone is wrong; which one is not told')]
    public function track(Request $request, CurrentCompany $current): JsonResponse
    {
        $data = $request->validate([
            'number' => ['required', 'string', 'max:30'],
            'phone' => ['required', 'string', 'max:30'],
            'visitor' => ['nullable', 'string', 'regex:/\A[A-Za-z0-9_-]{1,64}\z/'],
        ]);
        $phone = BdPhone::normalise($data['phone']) ?? throw new NotFoundHttpException;
        $tries = 'shop-track:'.$current->require()->id.':'.$phone;
        $own = isset($data['visitor']) ? $tries.':'.$data['visitor'] : null;

        // A visitor without a wrong try is always answered, or strangers could keep the customer out.
        if (RateLimiter::tooManyAttempts($tries, self::WRONG_NUMBERS) && ($own === null || RateLimiter::attempts($own) > 0)) {
            throw new ThrottleRequestsException(headers: ['Retry-After' => RateLimiter::availableIn($tries)]);
        }

        $order = SalesOrder::query()
            ->fromShop()
            ->where('number', trim($data['number']))
            ->whereRelation('delivery', 'phone', $phone)
            ->first();

        // The same answer whichever is wrong.
        if ($order === null) {
            RateLimiter::hit($tries, 600);

            if ($own !== null) {
                RateLimiter::hit($own, 600);
            }

            throw new NotFoundHttpException;
        }

        return $this->answer($order);
    }

    /**
     * Pay a shop order online
     *
     * Opens SSLCommerz's payment page for it.
     */
    #[UrlParam('id', 'integer', 'The order id.', example: ''.ApiExamples::SHOP_ORDER_ID)]
    #[BodyParam('return_url', 'string', 'Where the visitor goes afterwards: a plain path on the shop address set in the app. `?order=…&result=success|failed|cancelled` is added; `result` is only a hint, the order tells the truth.', example: 'http://127.0.0.1:8100/checkout/return')]
    #[ResponseFromFile('docs/shop-api/fixtures/en/payment-session.json')]
    #[Response(['error' => ['code' => 'payment_unavailable', 'message' => 'Online payment is not available right now.']], 422, 'Not an online order, or SSLCommerz refuses')]
    public function pay(Request $request, int $id, ShopPayments $payments): JsonResponse
    {
        $data = $request->validate(['return_url' => ['required', 'string', 'max:500', new OnShopAddress]]);
        $order = $this->order($id);
        $url = $payments->start($order, $data['return_url']);

        return response()->json(['data' => [
            'redirect_url' => $url,
            'expires_at' => $order->delivery?->payment_expires_at?->toIso8601String(),
        ]]);
    }

    /**
     * Check a shop order's payment
     *
     * Asks SSLCommerz again, for when its notice is late. While the return page waits: every few seconds, at most 5 times.
     */
    #[UrlParam('id', 'integer', 'The order id.', example: ''.ApiExamples::SHOP_ORDER_ID)]
    #[ResponseFromFile('docs/shop-api/fixtures/en/order-awaiting-payment.json')]
    public function checkPayment(int $id, ShopPayments $payments): JsonResponse
    {
        $payments->check($this->order($id));

        return $this->answer($this->order($id));
    }

    private function order(int $id): SalesOrder
    {
        return SalesOrder::query()->fromShop()->find($id) ?? throw new NotFoundHttpException;
    }

    private function answer(SalesOrder $order): JsonResponse
    {
        return response()->json(['data' => $this->data->of($order)]);
    }
}

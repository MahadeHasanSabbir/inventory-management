<?php

namespace App\Actions\Sales;

use App\Enums\DeliveryStatus;
use App\Enums\SalesChannel;
use App\Enums\SalesOrderStatus;
use App\Enums\ShopPaymentMethod;
use App\Models\SalesOrder;
use App\Models\SalesOrderDelivery;
use App\Models\ShopCouponUse;
use App\Models\Storefront;
use App\Services\Inventory\StockException;
use App\Services\Shop\DeliveryCharge;
use App\Services\Shop\PriceChanged;
use App\Services\Shop\Quote;
use App\Services\Shop\QuoteLine;
use App\Services\Shop\ShopException;
use App\Services\Shop\ShopNotices;
use App\Services\Shop\ShopQuotes;
use App\Support\Inventory\Quantity;
use App\Support\Money\CurrencyConverter;
use App\Support\Payments\SslCommerz;
use App\Support\Shop\BdPhone;
use App\Support\Tenancy\CurrentCompany;
use Brick\Math\BigDecimal;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * Places an order from the company's online shop: prices the cart again,
 * refuses it (PriceChanged) if the customer saw another total, and reserves the stock. An
 * order to be paid online waits for the payment for a while (see
 * ExpireShopOrder); any other is ready to pack.
 */
final class PlaceShopOrder
{
    /** How long an order waits for its online payment. */
    public const int PAYMENT_MINUTES = 45;

    /** Orders one phone number can have waiting to be shipped: each holds stock, and nobody has checked the number. */
    public const int MAX_OPEN_PER_PHONE = 5;

    /** The same for cash orders of a number that never had an order delivered or paid. */
    public const int MAX_OPEN_CASH_OF_NEW_PHONE = 2;

    public function __construct(
        private readonly ConfirmSalesOrder $confirm,
        private readonly ShopQuotes $quotes,
        private readonly DeliveryCharge $delivery,
        private readonly ShopNotices $notices,
        private readonly CurrencyConverter $converter,
        private readonly CurrentCompany $current,
    ) {}

    /**
     * @param  array{
     *     items: list<array{variant_id: int|string, quantity: int|float|string}>, zone_id: int|string, coupon?: string|null,
     *     payment_method: string, customer: array{name: string, phone: string, email?: string|null},
     *     address: array{line: string, area: string, city: string}, note?: string|null, expected_total: string, source: string
     * }  $data  validated
     * @return array{0: SalesOrder, 1: bool} the order, and whether this call created it
     *
     * @throws IdempotencyConflict when the key was used for a different request
     * @throws LockTimeoutException when another order of this phone number takes too long: perhaps this very one, so it may yet be placed
     */
    public function __invoke(array $data, string $idempotencyKey): array
    {
        $phone = BdPhone::normalise($data['customer']['phone']) ?? throw new LogicException('The phone number was not validated.');
        $place = fn (): array => OrderIdempotency::once(
            $idempotencyKey,
            $data,
            fn (array $key): SalesOrder => DB::transaction(fn (): SalesOrder => $this->place($data, $phone, $key), attempts: 3),
        );

        // One at a time per phone number, or orders sent together would not count each other.
        return Cache::lock("shop-order:{$this->current->require()->id}:{$phone}", 60)->block(10, $place);
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array{idempotency_key: string, idempotency_hash: string}  $key
     */
    private function place(array $data, string $phone, array $key): SalesOrder
    {
        $method = ShopPaymentMethod::from($data['payment_method']);

        if (! Storefront::current()?->takes($method)) {
            throw ShopException::because('payment_unavailable');
        }

        $this->ensureNotTooMany($phone, $method);

        $quote = $this->quotes->make($data['items'], (int) $data['zone_id'], $data['coupon'] ?? null, $phone, lockCoupon: true);
        $this->ensureCanBeOrdered($quote, $data['expected_total']);

        if ($method === ShopPaymentMethod::SslCommerz && ! SslCommerz::accepts($quote->total)) {
            throw ShopException::because('payment_unavailable');
        }

        $order = new SalesOrder([
            // Without a warehouse there is nothing to sell from.
            'warehouse_id' => $this->quotes->catalog->warehouseId() ?? throw ShopException::because('not_sellable', ['item' => __('shop.an_item')]),
            'currency' => $this->converter->baseCurrency(),
            'ordered_on' => $this->current->require()->today(),
            'note' => $data['note'] ?? null,
        ]);
        $order->forceFill(['channel' => SalesChannel::Shop, ...$key])->save();

        foreach ($quote->lines as $line) {
            $order->items()->save($line->item ?? throw new LogicException('A line without a price passed the checks.'));
        }

        $charge = $this->delivery->line($quote->delivery);

        if ($charge !== null) {
            $order->items()->save($charge);
        }

        $order->delivery()->create([
            'name' => $data['customer']['name'],
            'phone' => $phone,
            'email' => $data['customer']['email'] ?? null,
            'address' => $data['address']['line'],
            'area' => $data['address']['area'],
            'city' => $data['address']['city'],
            'zone' => $quote->zone->getTranslations('name'),
            'sales_order_item_id' => $charge?->id,
            'coupon' => $quote->coupon?->code,
            'source' => $data['source'],
            'payment_method' => $method,
            'payment_expires_at' => $method === ShopPaymentMethod::SslCommerz ? now()->addMinutes(self::PAYMENT_MINUTES) : null,
        ]);

        if ($quote->coupon !== null) {
            ShopCouponUse::query()->create(['shop_coupon_id' => $quote->coupon->id, 'sales_order_id' => $order->id, 'phone' => $phone]);
        }

        ($this->confirm)($order, null);
        $order->refresh();

        if (! $order->total->isEqualTo($quote->total)) {
            throw new LogicException("Order {$order->number} came to {$order->total}, its quote to {$quote->total}.");
        }

        if ($method === ShopPaymentMethod::CashOnDelivery) {
            $this->notices->newOrder($order);
        }

        return $order;
    }

    private function ensureNotTooMany(string $phone, ShopPaymentMethod $method): void
    {
        $orders = fn (): Builder => SalesOrderDelivery::query()->where('phone', $phone);
        $open = $orders()->whereRelation('salesOrder', 'status', SalesOrderStatus::Confirmed);

        if ($open->count() >= self::MAX_OPEN_PER_PHONE) {
            throw ShopException::because('too_many_orders');
        }

        if ($method !== ShopPaymentMethod::CashOnDelivery || $open->where('payment_method', $method)->count() < self::MAX_OPEN_CASH_OF_NEW_PHONE) {
            return;
        }

        $known = $orders()->where(fn (Builder $query) => $query
            ->where('status', DeliveryStatus::Delivered)
            ->orWhereRelation('salesOrder', 'paid_total', '>', 0))->exists();

        if (! $known) {
            throw ShopException::because('too_many_orders');
        }
    }

    /**
     * @param  string  $expectedTotal  what the customer saw
     */
    private function ensureCanBeOrdered(Quote $quote, string $expectedTotal): void
    {
        foreach ($quote->lines as $index => $line) {
            if ($line->problem !== null) {
                throw $this->refusal($line, $index);
            }
        }

        if ($quote->couponProblem !== null) {
            throw $quote->couponProblem;
        }

        if (! $quote->total->getAmount()->isEqualTo(BigDecimal::of($expectedTotal))) {
            throw PriceChanged::to($quote);
        }
    }

    private function refusal(QuoteLine $line, int $index): ShopException|StockException|ValidationException
    {
        $item = $line->variant?->displayName() ?? __('shop.an_item');

        return match ($line->problem) {
            'insufficient' => StockException::because('insufficient', [
                'item' => $item,
                'warehouse' => (string) $this->quotes->catalog->warehouse()?->name,
                'available' => Quantity::format((string) $line->available),
                'requested' => Quantity::format((string) $line->quantity),
            ]),
            'quantity_step' => ValidationException::withMessages(["items.{$index}.quantity" => __('validation.integer', ['attribute' => __('sales.fields.quantity')])]),
            default => ShopException::because('not_sellable', ['item' => $item]),
        };
    }
}

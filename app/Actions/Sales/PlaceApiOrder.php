<?php

namespace App\Actions\Sales;

use App\Enums\SalesChannel;
use App\Models\Customer;
use App\Models\ProductVariant;
use App\Models\SalesOrder;
use App\Models\Warehouse;
use App\Support\Localization\Regions;
use App\Support\Money\CurrencyConverter;
use App\Support\Tenancy\CurrentCompany;
use Brick\Math\BigDecimal;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Places an order sent by a shop through the API: creates it and confirms it
 * at once, so its stock is reserved (lots first-expiry-first-out). Either
 * all of that happens or nothing does.
 *
 * Safe to retry: the shop sends an idempotency key, and a repeat of the same
 * request returns the order already made. The same key with a different
 * request is refused.
 *
 * Lines without a price use the catalog price, converted into the order's
 * currency; tax comes from the product's tax rate.
 */
final class PlaceApiOrder
{
    public function __construct(
        private readonly ConfirmSalesOrder $confirm,
        private readonly CurrencyConverter $converter,
        private readonly CurrentCompany $current,
    ) {}

    /**
     * @param  array{
     *     external_ref?: string|null, customer_id?: int|null, customer_code?: string|null,
     *     warehouse_id?: int|null, currency?: string|null, customer_reference?: string|null, note?: string|null,
     *     items: list<array{variant_id?: int|null, sku?: string|null, quantity: int|float|string, unit_price?: int|float|string|null, discount_rate?: int|float|string|null}>
     * }  $data
     * @return array{0: SalesOrder, 1: bool} the order, and whether this call created it
     *
     * @throws IdempotencyConflict when the key was used for a different request
     */
    public function __invoke(array $data, string $idempotencyKey): array
    {
        $hash = self::fingerprint($data);

        if ($existing = $this->existing($idempotencyKey)) {
            return [$this->replay($existing, $hash), false];
        }

        try {
            return [$this->place($data, $idempotencyKey, $hash), true];
        } catch (UniqueConstraintViolationException $e) {
            // Another request with the same key got there first.
            $existing = $this->existing($idempotencyKey) ?? throw $e;

            return [$this->replay($existing, $hash), false];
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function fingerprint(array $data): string
    {
        $canonical = function (mixed $value) use (&$canonical): mixed {
            if (! is_array($value)) {
                return is_int($value) || is_float($value) ? (string) $value : $value;
            }

            if (! array_is_list($value)) {
                ksort($value);
            }

            return array_map($canonical, $value);
        };

        return hash('sha256', (string) json_encode($canonical($data)));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function place(array $data, string $idempotencyKey, string $hash): SalesOrder
    {
        return DB::transaction(function () use ($data, $idempotencyKey, $hash): SalesOrder {
            $customer = $this->customer($data);
            $warehouse = $this->warehouse($data['warehouse_id'] ?? null);
            $currency = $this->currency($data['currency'] ?? null, $customer);
            $rate = $this->converter->rate($currency);
            $variants = $this->variants($data['items']);

            $order = new SalesOrder([
                'customer_id' => $customer?->id,
                'warehouse_id' => $warehouse->id,
                'currency' => $currency,
                'exchange_rate' => (string) $rate,
                'ordered_on' => $this->current->require()->today(),
                'customer_reference' => $data['customer_reference'] ?? null,
                'note' => $data['note'] ?? null,
            ]);
            $order->forceFill([
                'channel' => SalesChannel::Api,
                'external_ref' => $data['external_ref'] ?? null,
                'idempotency_key' => $idempotencyKey,
                'idempotency_hash' => $hash,
            ])->save();

            foreach ($data['items'] as $index => $line) {
                $variant = $variants[$index];

                $order->items()->create([
                    'product_variant_id' => $variant->id,
                    'quantity' => (string) $line['quantity'],
                    'unit_price' => isset($line['unit_price']) ? (string) $line['unit_price'] : $this->catalogPrice($variant, $currency, $rate),
                    'discount_rate' => (string) ($line['discount_rate'] ?? '0'),
                    'tax_rate' => $variant->product->taxRate->rate ?? '0',
                ]);
            }

            ($this->confirm)($order, null);

            return $order->refresh();
        });
    }

    private function existing(string $idempotencyKey): ?SalesOrder
    {
        return SalesOrder::query()->where('idempotency_key', $idempotencyKey)->first();
    }

    private function replay(SalesOrder $order, string $hash): SalesOrder
    {
        if ($order->getAttribute('idempotency_hash') !== $hash) {
            throw IdempotencyConflict::forKey();
        }

        return $order;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function customer(array $data): ?Customer
    {
        if (filled($data['customer_id'] ?? null)) {
            return Customer::query()->find($data['customer_id'])
                ?? throw ValidationException::withMessages(['customer_id' => __('api.errors.unknown_customer')]);
        }

        if (filled($data['customer_code'] ?? null)) {
            return Customer::query()->where('code', strtoupper(trim((string) $data['customer_code'])))->first()
                ?? throw ValidationException::withMessages(['customer_code' => __('api.errors.unknown_customer')]);
        }

        return null;
    }

    private function warehouse(mixed $id): Warehouse
    {
        return Warehouse::activeOrDefault($id) ?? throw ValidationException::withMessages(['warehouse_id' => __('api.errors.unknown_warehouse')]);
    }

    private function currency(?string $requested, ?Customer $customer): string
    {
        $currency = strtoupper($requested ?? $customer->currency ?? $this->converter->baseCurrency());

        // Only a customer's stored currency can get here unchecked; the request validates its own.
        if (! Regions::isCurrency($currency)) {
            throw ValidationException::withMessages(['currency' => __('api.errors.unknown_currency', ['currency' => $currency])]);
        }

        return $currency;
    }

    /**
     * The variant for each line, by line index. Unknown ones fail validation;
     * inactive ones are refused when the order is confirmed.
     *
     * @param  list<array{variant_id?: int|null, sku?: string|null}>  $lines
     * @return array<int, ProductVariant>
     */
    private function variants(array $lines): array
    {
        $variants = ProductVariant::forLines($lines, ['product.taxRate']);
        $missing = [];

        foreach ($variants as $index => $variant) {
            if ($variant === null) {
                $field = filled($lines[$index]['variant_id'] ?? null) ? 'variant_id' : 'sku';
                $missing["items.{$index}.{$field}"] = __('api.errors.unknown_variant');
            }
        }

        if ($missing !== []) {
            throw ValidationException::withMessages($missing);
        }

        /** @var array<int, ProductVariant> $variants */
        return $variants;
    }

    /**
     * The catalog (base currency) price in the order's currency.
     */
    private function catalogPrice(ProductVariant $variant, string $currency, BigDecimal $rate): string
    {
        return (string) $this->converter->fromBase($variant->price, $currency, rate: $rate)->getAmount();
    }
}

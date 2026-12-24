<?php

namespace App\Actions\Sales;

use App\Models\SalesOrder;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Makes placing an order safe to retry: a repeat of the same request with the
 * same key returns the order already made, and the same key with a different
 * request is refused. A request that failed leaves its key free.
 */
final class OrderIdempotency
{
    /**
     * @param  array<string, mixed>  $request
     * @param  Closure(array{idempotency_key: string, idempotency_hash: string}): SalesOrder  $place  saves the order with these attributes, in one transaction
     * @return array{0: SalesOrder, 1: bool} the order, and whether this call created it
     *
     * @throws IdempotencyConflict when the key was used for a different request
     */
    public static function once(string $key, array $request, Closure $place): array
    {
        $hash = self::fingerprint($request);

        if ($existing = self::existing($key)) {
            return [self::replay($existing, $hash), false];
        }

        try {
            return [$place(['idempotency_key' => $key, 'idempotency_hash' => $hash]), true];
        } catch (UniqueConstraintViolationException $e) {
            // Another request with the same key got there first.
            $existing = self::existing($key) ?? throw $e;

            return [self::replay($existing, $hash), false];
        }
    }

    /**
     * @param  array<string, mixed>  $request
     */
    private static function fingerprint(array $request): string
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

        return hash('sha256', (string) json_encode($canonical($request)));
    }

    private static function existing(string $key): ?SalesOrder
    {
        return SalesOrder::query()->where('idempotency_key', $key)->first();
    }

    private static function replay(SalesOrder $order, string $hash): SalesOrder
    {
        if ($order->getAttribute('idempotency_hash') !== $hash) {
            throw IdempotencyConflict::forKey();
        }

        return $order;
    }
}

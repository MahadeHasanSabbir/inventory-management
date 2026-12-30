<?php

namespace App\Http\Api;

use Illuminate\Http\Request;

/**
 * The Idempotency-Key header that placing an order needs.
 */
final class IdempotencyKey
{
    public static function of(Request $request): string
    {
        $key = trim((string) $request->header('Idempotency-Key'));

        return $key !== '' && strlen($key) <= 100
            ? $key
            : throw ApiException::badRequest('idempotency_key_missing', __('api.errors.idempotency_key_missing'));
    }
}

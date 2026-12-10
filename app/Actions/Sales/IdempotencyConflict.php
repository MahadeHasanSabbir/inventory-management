<?php

namespace App\Actions\Sales;

use RuntimeException;

/**
 * An idempotency key was sent again with a different request.
 */
final class IdempotencyConflict extends RuntimeException
{
    public static function forKey(): self
    {
        return new self(__('api.errors.idempotency_key_reused'));
    }
}

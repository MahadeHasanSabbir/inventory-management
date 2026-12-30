<?php

namespace App\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A sign-in was refused by a rate limit: Filament's per-IP limit or the
 * per-email lockout (LoginThrottle).
 */
final class LoginLockedOut
{
    use Dispatchable;

    public function __construct(public readonly ?string $email) {}
}

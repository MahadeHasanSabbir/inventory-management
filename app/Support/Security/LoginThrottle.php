<?php

namespace App\Support\Security;

use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Account lockout: too many failed sign-ins for one email, from any number of
 * addresses, block that email for a while. Filament's own limit (5 a minute
 * per IP) covers a single attacker; this covers a spread-out guessing run.
 */
final class LoginThrottle
{
    public static function tooManyAttempts(string $email): bool
    {
        return RateLimiter::tooManyAttempts(self::key($email), config('security.lockout.max_attempts'));
    }

    public static function hit(string $email): void
    {
        RateLimiter::hit(self::key($email), config('security.lockout.decay_seconds'));
    }

    public static function clear(string $email): void
    {
        RateLimiter::clear(self::key($email));
    }

    public static function availableIn(string $email): int
    {
        return RateLimiter::availableIn(self::key($email));
    }

    private static function key(string $email): string
    {
        return 'login-email:'.sha1(Str::lower(trim($email)));
    }
}

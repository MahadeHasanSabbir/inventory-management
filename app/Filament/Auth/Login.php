<?php

namespace App\Filament\Auth;

use App\Events\LoginLockedOut;
use App\Support\Security\LoginThrottle;
use DanHarrin\LivewireRateLimiting\Exceptions\TooManyRequestsException;
use Filament\Auth\Http\Responses\Contracts\LoginResponse;
use Filament\Auth\Pages\Login as BaseLogin;
use Illuminate\Validation\ValidationException;

/**
 * Filament's sign-in plus the per-email lockout (LoginThrottle): wrong
 * passwords count against the email, a successful sign-in clears it, and a
 * locked email is refused before its password is checked. Both this lockout
 * and Filament's per-IP limit dispatch LoginLockedOut.
 */
class Login extends BaseLogin
{
    public function authenticate(): ?LoginResponse
    {
        $email = $this->attemptedEmail();

        if ($email !== null && LoginThrottle::tooManyAttempts($email)) {
            LoginLockedOut::dispatch($email);

            $this->getRateLimitedNotification(new TooManyRequestsException(
                static::class, 'authenticate', request()->ip(), LoginThrottle::availableIn($email),
            ))?->send();

            return null;
        }

        try {
            $response = parent::authenticate();
        } catch (ValidationException $exception) {
            if ($email !== null) {
                LoginThrottle::hit($email);
            }

            throw $exception;
        }

        if ($response !== null && $email !== null) {
            LoginThrottle::clear($email);
        }

        return $response;
    }

    /**
     * Filament's per-IP limit on password attempts (the MFA challenge has its own).
     *
     * @param  int  $maxAttempts
     * @param  int  $decaySeconds
     * @param  string|null  $method
     * @param  string|null  $component
     */
    protected function rateLimit($maxAttempts, $decaySeconds = 60, $method = null, $component = null): void
    {
        // The limiter is keyed by the calling method; name it here, or it would be this one.
        $method ??= debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, limit: 2)[1]['function'];

        try {
            parent::rateLimit($maxAttempts, $decaySeconds, $method, $component);
        } catch (TooManyRequestsException $exception) {
            LoginLockedOut::dispatch($this->attemptedEmail());

            throw $exception;
        }
    }

    private function attemptedEmail(): ?string
    {
        $email = $this->data['email'] ?? null;

        return is_string($email) && $email !== '' ? $email : null;
    }
}

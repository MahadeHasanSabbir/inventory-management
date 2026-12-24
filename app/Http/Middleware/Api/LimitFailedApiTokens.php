<?php

namespace App\Http\Middleware\Api;

use App\Enums\IpBlockReason;
use App\Support\Security\IpBlocklist;
use Closure;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/**
 * Slows down guessing API tokens: an address that keeps sending missing or
 * invalid ones gets 429, and in the end is blocked. Runs around the
 * authentication and only looks at its refusals, so a valid token always
 * works, also from an address others attack from.
 */
final class LimitFailedApiTokens
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($response->getStatusCode() !== Response::HTTP_UNAUTHORIZED) {
            return $response;
        }

        IpBlocklist::strike(IpBlockReason::Api, $request->ip());
        IpBlocklist::refuse($request->ip(), guest: true);

        $key = 'api-failed-tokens:'.IpBlocklist::network((string) $request->ip());

        if (RateLimiter::tooManyAttempts($key, config('security.api_failed_tokens_per_minute'))) {
            throw new ThrottleRequestsException(headers: ['Retry-After' => RateLimiter::availableIn($key)]);
        }

        RateLimiter::hit($key);

        return $response;
    }
}

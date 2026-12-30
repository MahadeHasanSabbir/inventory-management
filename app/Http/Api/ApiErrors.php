<?php

namespace App\Http\Api;

use App\Actions\Sales\IdempotencyConflict;
use App\Billing\BillingException;
use App\Http\Api\Shop\QuoteData;
use App\Services\Shop\PriceChanged;
use App\Support\Errors\UserFacingException;
use App\Support\Money\MissingExchangeRate;
use App\Support\Security\IpBlocked;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Exceptions\MissingAbilityException;
use Spatie\QueryBuilder\Exceptions\InvalidQuery;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

/**
 * Renders every error under /api as {"error": {"code", "message", ...}}.
 *
 * Codes are stable and documented; messages are for people and follow the
 * request's locale. Business rules (UserFacingException) use their reason as
 * the code, e.g. "insufficient" or "not_draft".
 */
final class ApiErrors
{
    public static function render(Throwable $e, Request $request): ?JsonResponse
    {
        if (! $request->is('api/*')) {
            return null;
        }

        // Laravel turns authorization failures into AccessDeniedHttpException before rendering.
        if ($e instanceof AccessDeniedHttpException && $e->getPrevious() instanceof AuthorizationException) {
            $e = $e->getPrevious();
        }

        [$status, $code, $message, $details] = match (true) {
            $e instanceof ApiException => [$e->getStatusCode(), $e->errorCode, $e->getMessage(), $e->details],
            $e instanceof IpBlocked => [403, 'ip_blocked', $e->getMessage(), []],
            $e instanceof IdempotencyConflict => [409, 'idempotency_key_reused', $e->getMessage(), []],
            $e instanceof PriceChanged => [422, $e->reason, $e->getMessage(), ['quote' => app(QuoteData::class)->of($e->quote)]],
            $e instanceof ValidationException => [422, 'validation_failed', __('api.errors.validation_failed'), ['fields' => $e->errors()]],
            $e instanceof AuthenticationException => [401, 'unauthenticated', __('api.errors.unauthenticated'), []],
            $e instanceof MissingAbilityException => [403, 'missing_ability', __('api.errors.missing_ability', ['abilities' => implode(', ', $e->abilities())]), []],
            $e instanceof AuthorizationException => [403, 'forbidden', __('api.errors.forbidden'), []],
            $e instanceof NotFoundHttpException => [404, 'not_found', __('api.errors.not_found'), []],
            $e instanceof ThrottleRequestsException => [429, 'too_many_requests', __('api.errors.too_many_requests'), []],
            $e instanceof InvalidQuery => [400, 'invalid_query', $e->getMessage(), []],
            $e instanceof BillingException => [403, $e->reason, $e->getMessage(), []],
            $e instanceof UserFacingException => [422, $e->reason, $e->getMessage(), []],
            $e instanceof MissingExchangeRate => [422, 'missing_exchange_rate', $e->getMessage(), []],
            $e instanceof HttpExceptionInterface => [$e->getStatusCode(), Str::snake(JsonResponse::$statusTexts[$e->getStatusCode()] ?? 'error'), $e->getMessage() ?: (JsonResponse::$statusTexts[$e->getStatusCode()] ?? 'Error'), []],
            default => [500, 'server_error', __('api.errors.server_error'), []],
        };

        if ($status === 500 && config('app.debug')) {
            // Laravel's own debug page (with the trace) is more useful while developing.
            return null;
        }

        $headers = $e instanceof HttpExceptionInterface ? $e->getHeaders() : [];

        return new JsonResponse(['error' => ['code' => $code, 'message' => $message, ...$details]], $status, $headers);
    }
}

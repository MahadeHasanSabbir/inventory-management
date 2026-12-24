<?php

namespace App\Http\Middleware\Api;

use App\Billing\PlanLimits;
use App\Http\Api\ApiCompany;
use App\Http\Api\ApiException;
use App\Support\Localization\Locales;
use App\Support\Tenancy\CurrentCompany;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Runs after Sanctum: makes the token's company the current company, and
 * refuses companies that may not use the API right now.
 *
 * - the token must belong to a company (not a user)
 * - the company must not be suspended, and its plan must include the API
 * - a read-only company (unpaid) can still read (and check carts), but not write
 *
 * The response language is ?locale=, else Accept-Language, else the company's.
 */
final class SetApiCompany
{
    /** POSTs that change nothing, and the one that only records money already taken. */
    private const array READ_ONLY_POSTS = ['api.v1.stock.check', 'api.v1.shop.quote', 'api.v1.shop.orders.track', 'api.v1.shop.orders.payment.check'];

    public function __construct(private readonly CurrentCompany $current) {}

    public function handle(Request $request, Closure $next): Response
    {
        $company = ApiCompany::of($request);

        if ($company === null) {
            throw new AuthenticationException;
        }

        app()->setLocale(Locales::resolve(
            is_string($request->query('locale')) ? $request->query('locale') : null,
            ...$this->acceptedLanguages($request),
            ...[$company->default_locale],
        ));

        if ($company->isSuspended()) {
            throw ApiException::forbidden('company_suspended', __('api.errors.company_suspended'));
        }

        if (! PlanLimits::hasFeature($company, 'api')) {
            throw ApiException::forbidden('feature_missing', __('api.errors.feature_missing'));
        }

        if (! $this->onlyReads($request) && $company->billing()->isLocked()) {
            throw ApiException::forbidden('read_only', __('api.errors.read_only'));
        }

        $this->current->set($company);

        return $next($request);
    }

    /**
     * GET requests, and the POSTs above.
     */
    private function onlyReads(Request $request): bool
    {
        return $request->isMethodSafe() || $request->routeIs(self::READ_ONLY_POSTS);
    }

    /**
     * Accept-Language codes in order of preference, without regions ("bn-BD" → "bn").
     *
     * @return list<string>
     */
    private function acceptedLanguages(Request $request): array
    {
        return array_map(
            fn (string $language): string => strtolower(strtok($language, '_-') ?: $language),
            $request->getLanguages(),
        );
    }
}

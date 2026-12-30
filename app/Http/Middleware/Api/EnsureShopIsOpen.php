<?php

namespace App\Http\Middleware\Api;

use App\Http\Api\ApiException;
use App\Models\Storefront;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The shop API answers only while the online shop is switched on in the panel.
 * Runs after SetApiCompany.
 */
final class EnsureShopIsOpen
{
    public function handle(Request $request, Closure $next): Response
    {
        if (Storefront::current()?->is_open !== true) {
            throw new ApiException(404, 'shop_closed', __('api.errors.shop_closed'));
        }

        return $next($request);
    }
}

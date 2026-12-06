<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\Localization\Locales;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Locale for every web request: the user's preference, else the guest's
 * session choice, else the app default. Inside a company the tenant
 * middleware may then fall back to the company default.
 */
class SetLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        app()->setLocale(Locales::resolve(
            $user instanceof User ? $user->locale : null,
            $request->hasSession() ? $request->session()->get('locale') : null,
        ));

        return $next($request);
    }
}

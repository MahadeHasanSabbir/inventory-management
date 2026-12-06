<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\Tenancy\CurrentCompany;
use Closure;
use Filament\Auth\MultiFactor\MultiFactorChallenge;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Used as the app panel's "MFA required" middleware. MFA is only forced when
 * the current company turned on "require MFA for owners and admins" and the
 * user holds one of those roles there.
 */
class EnsureCompanyMfaPolicy
{
    public function handle(Request $request, Closure $next): Response
    {
        $company = app(CurrentCompany::class)->get();
        $user = Filament::auth()->user();

        if ($company === null || ! $user instanceof User || ! $company->requiresMfaFor($user)) {
            return $next($request);
        }

        if (MultiFactorChallenge::make()->hasEnabledProviders($user)) {
            return $next($request);
        }

        return redirect()->guest(Filament::getSetUpRequiredMultiFactorAuthenticationUrl());
    }
}

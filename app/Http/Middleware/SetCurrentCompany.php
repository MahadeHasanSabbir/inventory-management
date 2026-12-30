<?php

namespace App\Http\Middleware;

use App\Models\Company;
use App\Models\User;
use App\Support\Localization\Locales;
use App\Support\Tenancy\CurrentCompany;
use Closure;
use Filament\Facades\Filament;
use Filament\Support\Facades\FilamentTimezone;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Filament tenant middleware: makes the panel's tenant the current company
 * (tenant scope + permission team), and applies its locale and timezone.
 */
class SetCurrentCompany
{
    public function __construct(private readonly CurrentCompany $current) {}

    public function handle(Request $request, Closure $next): Response
    {
        $company = Filament::getTenant();

        if (! $company instanceof Company) {
            return $next($request);
        }

        $this->current->set($company);

        $user = $request->user();

        if ($user instanceof User) {
            if ($user->last_company_id !== $company->id) {
                $user->forceFill(['last_company_id' => $company->id])->saveQuietly();
            }

            app()->setLocale(Locales::resolve($user->locale, $company->default_locale));
        }

        FilamentTimezone::set($company->timezone);

        return $next($request);
    }
}

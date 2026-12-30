<?php

namespace App\Http\Api;

use App\Models\Company;
use Illuminate\Http\Request;

/**
 * The company an API request authenticated as (the owner of its token).
 *
 * $request->user() is typed as a User, but Sanctum returns whatever owns the
 * token, which for this API is a Company; anything else gets null here.
 */
final class ApiCompany
{
    public static function of(Request $request): ?Company
    {
        $authenticated = ($request->getUserResolver())('sanctum');

        return $authenticated instanceof Company ? $authenticated : null;
    }
}

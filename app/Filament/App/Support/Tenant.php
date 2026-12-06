<?php

namespace App\Filament\App\Support;

use App\Models\Company;
use Filament\Facades\Filament;
use LogicException;

/**
 * The company of the current tenant-panel request.
 */
final class Tenant
{
    public static function company(): Company
    {
        $tenant = Filament::getTenant();

        return $tenant instanceof Company ? $tenant : throw new LogicException('No tenant company.');
    }

    public static function baseCurrency(): string
    {
        return self::company()->base_currency;
    }
}

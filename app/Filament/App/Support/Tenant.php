<?php

namespace App\Filament\App\Support;

use App\Models\Company;
use App\Models\User;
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

    /**
     * Today's date (Y-m-d) where the company is.
     */
    public static function today(): string
    {
        return self::company()->today()->toDateString();
    }

    /**
     * The signed-in user (tenant panel pages require one).
     */
    public static function user(): User
    {
        $user = auth()->user();

        return $user instanceof User ? $user : throw new LogicException('No signed-in user.');
    }
}

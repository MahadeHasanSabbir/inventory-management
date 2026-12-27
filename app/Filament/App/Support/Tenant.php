<?php

namespace App\Filament\App\Support;

use App\Billing\PlanLimits;
use App\Models\Company;
use App\Models\User;
use App\Support\Money\MoneyFormatter;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Brick\Money\Money;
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
     * A base-currency amount ("1250.5") as money: "BDT 1,250.50".
     */
    public static function money(BigDecimal|string $amount): string
    {
        return MoneyFormatter::format(Money::of($amount, self::baseCurrency(), roundingMode: RoundingMode::HalfUp));
    }

    /**
     * Today's date (Y-m-d) where the company is.
     */
    public static function today(): string
    {
        return self::company()->today()->toDateString();
    }

    /**
     * Whether the company's plan includes the online shop.
     */
    public static function hasShop(): bool
    {
        return PlanLimits::hasShop(self::company());
    }

    /**
     * Whether the signed-in user's role in the current company grants a
     * permission. False outside a tenant request, so it is safe in canAccess().
     */
    public static function allows(string $permission): bool
    {
        $user = auth()->user();
        $company = Filament::getTenant();

        return $user instanceof User && $company instanceof Company && $user->hasCompanyPermission($company, $permission);
    }

    /**
     * Whether the signed-in user may know what goods were bought for: those who
     * see purchase orders or profit reports do, cashiers don't.
     */
    public static function seesCosts(): bool
    {
        return self::allows('purchasing.view') || self::allows('reports.view');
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

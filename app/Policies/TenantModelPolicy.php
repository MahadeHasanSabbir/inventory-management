<?php

namespace App\Policies;

use App\Billing\PlanLimits;
use App\Models\User;
use App\Support\Tenancy\CurrentCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Base for tenant-model policies: abilities map to "resource.action"
 * permissions in the current company, and a record must belong to it.
 */
abstract class TenantModelPolicy
{
    protected function can(User $user, string $permission, ?Model $record = null): bool
    {
        $company = app(CurrentCompany::class)->get();

        if ($company === null) {
            return false;
        }

        if ($record !== null && (int) $record->getAttribute('company_id') !== (int) $company->getKey()) {
            return false;
        }

        return $user->hasCompanyPermission($company, $permission);
    }

    /**
     * Whether the current company's plan has room for one more (see PlanLimits).
     */
    protected function withinPlan(string $limit): bool
    {
        $company = app(CurrentCompany::class)->get();

        return $company !== null && PlanLimits::canAdd($company, $limit);
    }

    /**
     * Whether the current company's plan includes a feature.
     */
    protected function hasFeature(string $feature): bool
    {
        $company = app(CurrentCompany::class)->get();

        return $company !== null && PlanLimits::hasFeature($company, $feature);
    }

    /**
     * Whether other records refer to this one (e.g. a customer's orders), so
     * it can only be deactivated. Tables load `{relation}_exists` with their
     * rows (withExists) to save a query per row.
     */
    protected function hasRelated(Model $record, string $relation): bool
    {
        $loaded = Str::snake($relation).'_exists';

        return $record->hasAttribute($loaded)
            ? (bool) $record->getAttribute($loaded)
            : $record->{$relation}()->exists();
    }
}

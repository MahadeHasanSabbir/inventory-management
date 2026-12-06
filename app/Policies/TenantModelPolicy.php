<?php

namespace App\Policies;

use App\Models\User;
use App\Support\Tenancy\CurrentCompany;
use Illuminate\Database\Eloquent\Model;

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
}

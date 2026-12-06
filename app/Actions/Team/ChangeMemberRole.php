<?php

namespace App\Actions\Team;

use App\Enums\CompanyRole;
use App\Models\Company;
use App\Models\User;

final class ChangeMemberRole
{
    public function __invoke(Company $company, User $actor, User $member, CompanyRole $role): void
    {
        if (! $actor->hasCompanyPermission($company, 'members.manage')) {
            throw new TeamActionException(__('team.errors.not_allowed'));
        }

        if ($actor->is($member)) {
            throw new TeamActionException(__('team.errors.cannot_change_own_role'));
        }

        $current = $member->roleIn($company) ?? throw new TeamActionException(__('team.errors.not_member'));

        // Only an owner may grant or take away ownership.
        $touchesOwnership = $current === CompanyRole::Owner || $role === CompanyRole::Owner;

        if ($touchesOwnership && $actor->roleIn($company) !== CompanyRole::Owner) {
            throw new TeamActionException(__('team.errors.owner_only'));
        }

        $member->assignRoleIn($company, $role);
    }
}

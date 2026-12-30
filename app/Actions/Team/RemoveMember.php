<?php

namespace App\Actions\Team;

use App\Enums\CompanyRole;
use App\Models\Company;
use App\Models\User;

final class RemoveMember
{
    public function __invoke(Company $company, User $actor, User $member): void
    {
        if (! $actor->hasCompanyPermission($company, 'members.manage')) {
            throw new TeamActionException(__('team.errors.not_allowed'));
        }

        if ($actor->is($member)) {
            throw new TeamActionException(__('team.errors.cannot_remove_self'));
        }

        $role = $member->roleIn($company) ?? throw new TeamActionException(__('team.errors.not_member'));

        if ($role === CompanyRole::Owner && $actor->roleIn($company) !== CompanyRole::Owner) {
            throw new TeamActionException(__('team.errors.owner_only'));
        }

        $company->removeMember($member);
    }
}

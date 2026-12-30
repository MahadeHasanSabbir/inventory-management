<?php

namespace App\Policies;

use App\Models\Activity;
use App\Models\User;

/**
 * Read-only: the audit trail is written by RecordsActivity and never edited.
 */
class ActivityPolicy extends TenantModelPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->can($user, 'activity.view');
    }

    public function view(User $user, Activity $activity): bool
    {
        return $this->can($user, 'activity.view', $activity);
    }
}

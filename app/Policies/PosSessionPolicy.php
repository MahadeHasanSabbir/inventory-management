<?php

namespace App\Policies;

use App\Models\PosSession;
use App\Models\User;
use App\Policies\Concerns\ReadOnlyRecords;

class PosSessionPolicy extends TenantModelPolicy
{
    use ReadOnlyRecords;

    public function viewAny(User $user): bool
    {
        return $this->can($user, 'pos.view') || $this->can($user, 'pos.manage');
    }

    /**
     * Anyone who sees the takings, and cashiers their own shifts.
     */
    public function view(User $user, PosSession $session): bool
    {
        return $this->can($user, 'pos.view', $session)
            || $this->can($user, 'pos.manage', $session)
            || ($session->opened_by === $user->id && $this->can($user, 'pos.sell', $session));
    }

    /**
     * Cashiers close their own shift; managers close any left open.
     */
    public function close(User $user, PosSession $session): bool
    {
        return $session->isOpen() && (
            $this->can($user, 'pos.manage', $session)
            || ($session->opened_by === $user->id && $this->can($user, 'pos.sell', $session))
        );
    }
}

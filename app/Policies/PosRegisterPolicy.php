<?php

namespace App\Policies;

use App\Models\PosRegister;
use App\Models\User;

class PosRegisterPolicy extends TenantModelPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->can($user, 'pos.manage');
    }

    public function view(User $user, PosRegister $register): bool
    {
        return $this->can($user, 'pos.manage', $register);
    }

    public function create(User $user): bool
    {
        return $this->can($user, 'pos.manage') && $this->withinPlan('pos_registers');
    }

    public function update(User $user, PosRegister $register): bool
    {
        return $this->can($user, 'pos.manage', $register);
    }

    public function delete(User $user, PosRegister $register): bool
    {
        // Sessions refer to the register; one that was used can only be deactivated.
        return $this->can($user, 'pos.manage', $register) && ! $this->hasRelated($register, 'sessions');
    }
}

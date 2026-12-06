<?php

namespace App\Policies;

use App\Models\Unit;
use App\Models\User;

class UnitPolicy extends TenantModelPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->can($user, 'catalog.manage');
    }

    public function view(User $user, Unit $record): bool
    {
        return $this->can($user, 'catalog.manage', $record);
    }

    public function create(User $user): bool
    {
        return $this->can($user, 'catalog.manage');
    }

    public function update(User $user, Unit $record): bool
    {
        return $this->can($user, 'catalog.manage', $record);
    }

    public function delete(User $user, Unit $record): bool
    {
        // Products keep their unit; a unit in use cannot go.
        return $this->can($user, 'catalog.manage', $record) && ! $record->products()->withTrashed()->exists();
    }
}

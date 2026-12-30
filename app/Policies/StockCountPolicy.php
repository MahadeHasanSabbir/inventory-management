<?php

namespace App\Policies;

use App\Models\StockCount;
use App\Models\User;

class StockCountPolicy extends TenantModelPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->can($user, 'inventory.view');
    }

    public function view(User $user, StockCount $count): bool
    {
        return $this->can($user, 'inventory.view', $count);
    }

    public function create(User $user): bool
    {
        return $this->can($user, 'inventory.count');
    }

    /**
     * Entering counted quantities and scanning.
     */
    public function update(User $user, StockCount $count): bool
    {
        return $count->isDraft() && $this->can($user, 'inventory.count', $count);
    }

    public function delete(User $user, StockCount $count): bool
    {
        return $count->isDraft() && $this->can($user, 'inventory.count', $count);
    }

    public function post(User $user, StockCount $count): bool
    {
        return $count->isDraft() && $this->can($user, 'inventory.post', $count);
    }
}

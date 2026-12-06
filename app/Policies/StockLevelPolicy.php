<?php

namespace App\Policies;

use App\Models\StockLevel;
use App\Models\User;

/**
 * Read-only: stock changes only through documents and StockService.
 */
class StockLevelPolicy extends TenantModelPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->can($user, 'inventory.view');
    }

    public function view(User $user, StockLevel $level): bool
    {
        return $this->can($user, 'inventory.view', $level);
    }
}

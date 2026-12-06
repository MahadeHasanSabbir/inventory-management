<?php

namespace App\Policies;

use App\Models\StockMovement;
use App\Models\User;

/**
 * Read-only: the ledger is written by StockService and never edited.
 */
class StockMovementPolicy extends TenantModelPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->can($user, 'inventory.view');
    }

    public function view(User $user, StockMovement $movement): bool
    {
        return $this->can($user, 'inventory.view', $movement);
    }
}

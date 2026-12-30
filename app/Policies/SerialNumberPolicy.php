<?php

namespace App\Policies;

use App\Models\SerialNumber;
use App\Models\User;

/**
 * Read-only: serials are created and moved by StockService.
 */
class SerialNumberPolicy extends TenantModelPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->can($user, 'inventory.view');
    }

    public function view(User $user, SerialNumber $serial): bool
    {
        return $this->can($user, 'inventory.view', $serial);
    }
}

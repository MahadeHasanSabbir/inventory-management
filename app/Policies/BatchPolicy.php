<?php

namespace App\Policies;

use App\Models\Batch;
use App\Models\User;

/**
 * Batches are created by receipts and adjustments; their dates can be corrected.
 */
class BatchPolicy extends TenantModelPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->can($user, 'inventory.view');
    }

    public function view(User $user, Batch $batch): bool
    {
        return $this->can($user, 'inventory.view', $batch);
    }

    public function update(User $user, Batch $batch): bool
    {
        return $this->can($user, 'inventory.post', $batch);
    }
}

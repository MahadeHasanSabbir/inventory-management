<?php

namespace App\Policies;

use App\Models\StockAdjustment;
use App\Models\User;

class StockAdjustmentPolicy extends TenantModelPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->can($user, 'inventory.view');
    }

    public function view(User $user, StockAdjustment $adjustment): bool
    {
        return $this->can($user, 'inventory.view', $adjustment);
    }

    public function create(User $user): bool
    {
        return $this->can($user, 'inventory.adjust');
    }

    public function update(User $user, StockAdjustment $adjustment): bool
    {
        return $adjustment->isDraft() && $this->can($user, 'inventory.adjust', $adjustment);
    }

    public function delete(User $user, StockAdjustment $adjustment): bool
    {
        return $adjustment->isDraft() && $this->can($user, 'inventory.adjust', $adjustment);
    }

    public function post(User $user, StockAdjustment $adjustment): bool
    {
        return $adjustment->isDraft() && $this->can($user, 'inventory.post', $adjustment);
    }
}

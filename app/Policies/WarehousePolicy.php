<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Warehouse;

class WarehousePolicy extends TenantModelPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->can($user, 'warehouses.manage');
    }

    public function view(User $user, Warehouse $warehouse): bool
    {
        return $this->can($user, 'warehouses.manage', $warehouse);
    }

    public function create(User $user): bool
    {
        return $this->can($user, 'warehouses.manage') && $this->withinPlan('warehouses');
    }

    public function update(User $user, Warehouse $warehouse): bool
    {
        return $this->can($user, 'warehouses.manage', $warehouse);
    }

    public function delete(User $user, Warehouse $warehouse): bool
    {
        // Stock history refers to the warehouse; one that was used can only be deactivated.
        return $this->can($user, 'warehouses.manage', $warehouse) && ! $warehouse->is_default && ! $warehouse->hasHistory();
    }
}

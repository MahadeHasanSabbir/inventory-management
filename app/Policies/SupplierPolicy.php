<?php

namespace App\Policies;

use App\Models\Supplier;
use App\Models\User;

class SupplierPolicy extends TenantModelPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->can($user, 'suppliers.view');
    }

    public function view(User $user, Supplier $supplier): bool
    {
        return $this->can($user, 'suppliers.view', $supplier);
    }

    public function create(User $user): bool
    {
        return $this->can($user, 'suppliers.manage');
    }

    public function update(User $user, Supplier $supplier): bool
    {
        return $this->can($user, 'suppliers.manage', $supplier);
    }

    public function delete(User $user, Supplier $supplier): bool
    {
        // Orders refer to the supplier; one that was ordered from can only be deactivated.
        // The suppliers table loads purchase_orders_exists with its rows.
        $hasOrders = $supplier->hasAttribute('purchase_orders_exists')
            ? (bool) $supplier->getAttribute('purchase_orders_exists')
            : $supplier->purchaseOrders()->exists();

        return $this->can($user, 'suppliers.manage', $supplier) && ! $hasOrders;
    }
}

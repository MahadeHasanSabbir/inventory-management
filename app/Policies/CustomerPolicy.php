<?php

namespace App\Policies;

use App\Models\Customer;
use App\Models\User;

class CustomerPolicy extends TenantModelPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->can($user, 'customers.view');
    }

    public function view(User $user, Customer $customer): bool
    {
        return $this->can($user, 'customers.view', $customer);
    }

    public function create(User $user): bool
    {
        return $this->can($user, 'customers.manage');
    }

    public function update(User $user, Customer $customer): bool
    {
        return $this->can($user, 'customers.manage', $customer);
    }

    public function delete(User $user, Customer $customer): bool
    {
        // Orders refer to the customer; one that was sold to can only be deactivated.
        return $this->can($user, 'customers.manage', $customer) && ! $this->hasRelated($customer, 'salesOrders');
    }
}

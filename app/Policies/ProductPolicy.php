<?php

namespace App\Policies;

use App\Models\Product;
use App\Models\User;

class ProductPolicy extends TenantModelPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->can($user, 'products.view');
    }

    public function view(User $user, Product $product): bool
    {
        return $this->can($user, 'products.view', $product);
    }

    public function create(User $user): bool
    {
        return $this->can($user, 'products.create') && $this->withinPlan('products');
    }

    public function update(User $user, Product $product): bool
    {
        return $this->can($user, 'products.update', $product);
    }

    public function delete(User $user, Product $product): bool
    {
        return $this->can($user, 'products.delete', $product);
    }

    public function deleteAny(User $user): bool
    {
        return $this->can($user, 'products.delete');
    }
}

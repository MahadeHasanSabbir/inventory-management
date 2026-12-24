<?php

namespace App\Policies;

use App\Models\ShopPage;
use App\Models\User;

class ShopPagePolicy extends TenantModelPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->can($user, 'shop.view');
    }

    public function view(User $user, ShopPage $page): bool
    {
        return $this->can($user, 'shop.view', $page);
    }

    public function create(User $user): bool
    {
        return $this->can($user, 'shop.manage');
    }

    public function update(User $user, ShopPage $page): bool
    {
        return $this->can($user, 'shop.manage', $page);
    }

    public function delete(User $user, ShopPage $page): bool
    {
        return $this->can($user, 'shop.manage', $page);
    }
}

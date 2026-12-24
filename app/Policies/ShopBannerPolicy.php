<?php

namespace App\Policies;

use App\Models\ShopBanner;
use App\Models\User;

class ShopBannerPolicy extends TenantModelPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->can($user, 'shop.view');
    }

    public function view(User $user, ShopBanner $banner): bool
    {
        return $this->can($user, 'shop.view', $banner);
    }

    public function create(User $user): bool
    {
        return $this->can($user, 'shop.manage');
    }

    public function update(User $user, ShopBanner $banner): bool
    {
        return $this->can($user, 'shop.manage', $banner);
    }

    public function delete(User $user, ShopBanner $banner): bool
    {
        return $this->can($user, 'shop.manage', $banner);
    }

    public function reorder(User $user): bool
    {
        return $this->can($user, 'shop.manage');
    }
}

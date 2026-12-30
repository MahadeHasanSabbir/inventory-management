<?php

namespace App\Policies;

use App\Models\ShopCoupon;
use App\Models\User;

class ShopCouponPolicy extends TenantModelPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->can($user, 'shop.view');
    }

    public function view(User $user, ShopCoupon $coupon): bool
    {
        return $this->can($user, 'shop.view', $coupon);
    }

    public function create(User $user): bool
    {
        return $this->can($user, 'shop.manage');
    }

    public function update(User $user, ShopCoupon $coupon): bool
    {
        return $this->can($user, 'shop.manage', $coupon);
    }

    public function delete(User $user, ShopCoupon $coupon): bool
    {
        return $this->can($user, 'shop.manage', $coupon) && ! $this->hasRelated($coupon, 'uses');
    }
}

<?php

namespace App\Policies;

use App\Models\DeliveryZone;
use App\Models\User;

class DeliveryZonePolicy extends TenantModelPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->can($user, 'shop.view');
    }

    public function view(User $user, DeliveryZone $zone): bool
    {
        return $this->can($user, 'shop.view', $zone);
    }

    public function create(User $user): bool
    {
        return $this->can($user, 'shop.manage');
    }

    public function update(User $user, DeliveryZone $zone): bool
    {
        return $this->can($user, 'shop.manage', $zone);
    }

    public function delete(User $user, DeliveryZone $zone): bool
    {
        return $this->can($user, 'shop.manage', $zone);
    }

    public function reorder(User $user): bool
    {
        return $this->can($user, 'shop.manage');
    }
}

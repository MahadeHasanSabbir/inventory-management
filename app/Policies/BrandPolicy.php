<?php

namespace App\Policies;

use App\Models\Brand;
use App\Models\User;

class BrandPolicy extends TenantModelPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->can($user, 'catalog.manage');
    }

    public function view(User $user, Brand $record): bool
    {
        return $this->can($user, 'catalog.manage', $record);
    }

    public function create(User $user): bool
    {
        return $this->can($user, 'catalog.manage');
    }

    public function update(User $user, Brand $record): bool
    {
        return $this->can($user, 'catalog.manage', $record);
    }

    public function delete(User $user, Brand $record): bool
    {
        return $this->can($user, 'catalog.manage', $record);
    }
}

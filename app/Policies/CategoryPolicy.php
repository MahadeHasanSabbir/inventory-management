<?php

namespace App\Policies;

use App\Models\Category;
use App\Models\User;

class CategoryPolicy extends TenantModelPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->can($user, 'catalog.manage');
    }

    public function view(User $user, Category $record): bool
    {
        return $this->can($user, 'catalog.manage', $record);
    }

    public function create(User $user): bool
    {
        return $this->can($user, 'catalog.manage');
    }

    public function update(User $user, Category $record): bool
    {
        return $this->can($user, 'catalog.manage', $record);
    }

    public function delete(User $user, Category $record): bool
    {
        return $this->can($user, 'catalog.manage', $record);
    }
}

<?php

namespace App\Policies;

use App\Models\TaxRate;
use App\Models\User;

class TaxRatePolicy extends TenantModelPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->can($user, 'catalog.manage');
    }

    public function view(User $user, TaxRate $record): bool
    {
        return $this->can($user, 'catalog.manage', $record);
    }

    public function create(User $user): bool
    {
        return $this->can($user, 'catalog.manage');
    }

    public function update(User $user, TaxRate $record): bool
    {
        return $this->can($user, 'catalog.manage', $record);
    }

    public function delete(User $user, TaxRate $record): bool
    {
        return $this->can($user, 'catalog.manage', $record);
    }
}

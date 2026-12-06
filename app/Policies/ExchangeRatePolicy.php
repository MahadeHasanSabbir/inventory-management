<?php

namespace App\Policies;

use App\Models\ExchangeRate;
use App\Models\User;

class ExchangeRatePolicy extends TenantModelPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->can($user, 'exchange_rates.view');
    }

    public function view(User $user, ExchangeRate $rate): bool
    {
        return $this->can($user, 'exchange_rates.view', $rate);
    }

    public function create(User $user): bool
    {
        return $this->can($user, 'exchange_rates.manage');
    }

    public function update(User $user, ExchangeRate $rate): bool
    {
        return $this->can($user, 'exchange_rates.manage', $rate);
    }

    public function delete(User $user, ExchangeRate $rate): bool
    {
        return $this->can($user, 'exchange_rates.manage', $rate);
    }
}

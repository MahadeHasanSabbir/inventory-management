<?php

namespace App\Policies;

use App\Models\SalesReturn;
use App\Models\User;
use App\Policies\Concerns\ReadOnlyRecords;

/**
 * Returns are created from their sales order and never edited: they are the
 * record behind the stock movements and the customer's credit.
 */
class SalesReturnPolicy extends TenantModelPolicy
{
    use ReadOnlyRecords;

    public function viewAny(User $user): bool
    {
        return $this->can($user, 'sales.view');
    }

    public function view(User $user, SalesReturn $return): bool
    {
        return $this->can($user, 'sales.view', $return);
    }
}

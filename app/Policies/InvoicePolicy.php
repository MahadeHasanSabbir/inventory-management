<?php

namespace App\Policies;

use App\Models\Invoice;
use App\Models\User;
use App\Policies\Concerns\ReadOnlyRecords;

/**
 * Invoices are issued by fulfilling a sales order and never edited.
 */
class InvoicePolicy extends TenantModelPolicy
{
    use ReadOnlyRecords;

    public function viewAny(User $user): bool
    {
        return $this->can($user, 'sales.view');
    }

    public function view(User $user, Invoice $invoice): bool
    {
        return $this->can($user, 'sales.view', $invoice);
    }
}

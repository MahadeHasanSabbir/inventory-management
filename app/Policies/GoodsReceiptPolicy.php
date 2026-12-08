<?php

namespace App\Policies;

use App\Models\GoodsReceipt;
use App\Models\User;
use App\Policies\Concerns\ReadOnlyRecords;

/**
 * Receipts are created by receiving a purchase order and never edited:
 * they are the record behind the stock movements.
 */
class GoodsReceiptPolicy extends TenantModelPolicy
{
    use ReadOnlyRecords;

    public function viewAny(User $user): bool
    {
        return $this->can($user, 'purchasing.view');
    }

    public function view(User $user, GoodsReceipt $receipt): bool
    {
        return $this->can($user, 'purchasing.view', $receipt);
    }
}

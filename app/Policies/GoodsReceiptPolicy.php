<?php

namespace App\Policies;

use App\Models\GoodsReceipt;
use App\Models\User;

/**
 * Receipts are created by receiving a purchase order and never edited:
 * they are the record behind the stock movements.
 */
class GoodsReceiptPolicy extends TenantModelPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->can($user, 'purchasing.view');
    }

    public function view(User $user, GoodsReceipt $receipt): bool
    {
        return $this->can($user, 'purchasing.view', $receipt);
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, GoodsReceipt $receipt): bool
    {
        return false;
    }

    public function delete(User $user, GoodsReceipt $receipt): bool
    {
        return false;
    }
}

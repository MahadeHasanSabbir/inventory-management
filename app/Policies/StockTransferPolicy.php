<?php

namespace App\Policies;

use App\Enums\TransferStatus;
use App\Models\StockTransfer;
use App\Models\User;

class StockTransferPolicy extends TenantModelPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->can($user, 'inventory.view');
    }

    public function view(User $user, StockTransfer $transfer): bool
    {
        return $this->can($user, 'inventory.view', $transfer);
    }

    public function create(User $user): bool
    {
        return $this->can($user, 'inventory.transfer');
    }

    public function update(User $user, StockTransfer $transfer): bool
    {
        return $transfer->isDraft() && $this->can($user, 'inventory.transfer', $transfer);
    }

    public function delete(User $user, StockTransfer $transfer): bool
    {
        return $transfer->isDraft() && $this->can($user, 'inventory.transfer', $transfer);
    }

    public function dispatch(User $user, StockTransfer $transfer): bool
    {
        return $transfer->isDraft() && $this->can($user, 'inventory.transfer', $transfer);
    }

    public function receive(User $user, StockTransfer $transfer): bool
    {
        return $transfer->status === TransferStatus::InTransit && $this->can($user, 'inventory.transfer', $transfer);
    }
}

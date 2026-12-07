<?php

namespace App\Policies;

use App\Enums\PurchaseOrderStatus;
use App\Models\PurchaseOrder;
use App\Models\User;

class PurchaseOrderPolicy extends TenantModelPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->can($user, 'purchasing.view');
    }

    public function view(User $user, PurchaseOrder $order): bool
    {
        return $this->can($user, 'purchasing.view', $order);
    }

    public function create(User $user): bool
    {
        return $this->can($user, 'purchasing.create');
    }

    public function update(User $user, PurchaseOrder $order): bool
    {
        return $order->isDraft() && $this->can($user, 'purchasing.create', $order);
    }

    public function delete(User $user, PurchaseOrder $order): bool
    {
        return $this->update($user, $order);
    }

    public function place(User $user, PurchaseOrder $order): bool
    {
        return $order->isDraft() && $this->can($user, 'purchasing.order', $order);
    }

    public function cancel(User $user, PurchaseOrder $order): bool
    {
        return $order->status->isCancellable() && $this->can($user, 'purchasing.order', $order);
    }

    public function close(User $user, PurchaseOrder $order): bool
    {
        return $order->status === PurchaseOrderStatus::PartiallyReceived && $this->can($user, 'purchasing.order', $order);
    }

    public function receive(User $user, PurchaseOrder $order): bool
    {
        return $order->status->isOpen() && $this->can($user, 'purchasing.receive', $order);
    }
}

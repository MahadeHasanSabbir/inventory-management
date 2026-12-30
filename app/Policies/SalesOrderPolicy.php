<?php

namespace App\Policies;

use App\Enums\SalesChannel;
use App\Enums\SalesOrderStatus;
use App\Models\SalesOrder;
use App\Models\User;

class SalesOrderPolicy extends TenantModelPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->can($user, 'sales.view');
    }

    public function view(User $user, SalesOrder $order): bool
    {
        return $this->can($user, 'sales.view', $order);
    }

    public function create(User $user): bool
    {
        return $this->can($user, 'sales.create') && $this->withinPlan('monthly_orders');
    }

    public function update(User $user, SalesOrder $order): bool
    {
        return $order->isDraft() && $this->can($user, 'sales.create', $order);
    }

    public function delete(User $user, SalesOrder $order): bool
    {
        return $this->update($user, $order);
    }

    public function confirm(User $user, SalesOrder $order): bool
    {
        return $order->isDraft() && $this->can($user, 'sales.confirm', $order);
    }

    public function cancel(User $user, SalesOrder $order): bool
    {
        // Money taken in advance is refunded first (as CancelSalesOrder requires).
        return $order->status->isCancellable() && $order->paid_total->isZero() && $this->can($user, 'sales.confirm', $order);
    }

    public function fulfil(User $user, SalesOrder $order): bool
    {
        return $order->status === SalesOrderStatus::Confirmed && ! $order->delivery?->awaitsPayment() && $this->can($user, 'sales.fulfil', $order);
    }

    /**
     * Report where an online order's parcel is.
     */
    public function updateDelivery(User $user, SalesOrder $order): bool
    {
        return ($order->delivery?->choices() ?? []) !== [] && $this->can($user, 'sales.fulfil', $order);
    }

    public function recordPayment(User $user, SalesOrder $order): bool
    {
        return $order->status->acceptsPayments() && $order->balance()->isPositive() && $this->can($user, 'sales.payments', $order);
    }

    public function refund(User $user, SalesOrder $order): bool
    {
        return $order->status->acceptsPayments() && $order->refundable()->isPositive() && $this->can($user, 'sales.payments', $order);
    }

    public function returnGoods(User $user, SalesOrder $order): bool
    {
        return $order->status->isFulfilled() && $this->can($user, 'sales.returns', $order);
    }

    /**
     * The till receipt of a POS sale: whoever may see the order, and the
     * cashier of the session it was rung up in.
     */
    public function printReceipt(User $user, SalesOrder $order): bool
    {
        if ($order->channel !== SalesChannel::Pos) {
            return false;
        }

        return $this->can($user, 'sales.view', $order) || (
            $this->can($user, 'pos.sell', $order)
            && $order->loadMissing('posSession')->posSession?->opened_by === $user->id
        );
    }
}

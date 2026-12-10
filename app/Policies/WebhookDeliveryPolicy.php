<?php

namespace App\Policies;

use App\Models\User;
use App\Models\WebhookDelivery;

/**
 * Deliveries are a log: seen (and resent) by whoever manages webhooks, never edited.
 */
class WebhookDeliveryPolicy extends TenantModelPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->can($user, 'webhooks.manage');
    }

    public function view(User $user, WebhookDelivery $delivery): bool
    {
        return $this->can($user, 'webhooks.manage', $delivery);
    }
}

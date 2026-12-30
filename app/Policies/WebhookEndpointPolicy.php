<?php

namespace App\Policies;

use App\Models\User;
use App\Models\WebhookEndpoint;

class WebhookEndpointPolicy extends TenantModelPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->can($user, 'webhooks.manage');
    }

    public function view(User $user, WebhookEndpoint $endpoint): bool
    {
        return $this->can($user, 'webhooks.manage', $endpoint);
    }

    public function create(User $user): bool
    {
        return $this->can($user, 'webhooks.manage');
    }

    public function update(User $user, WebhookEndpoint $endpoint): bool
    {
        return $this->can($user, 'webhooks.manage', $endpoint);
    }

    public function delete(User $user, WebhookEndpoint $endpoint): bool
    {
        return $this->can($user, 'webhooks.manage', $endpoint);
    }
}

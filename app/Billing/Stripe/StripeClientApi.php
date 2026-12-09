<?php

namespace App\Billing\Stripe;

use Stripe\StripeClient;

/**
 * StripeApi over the official client (config: services.stripe.secret).
 */
final class StripeClientApi implements StripeApi
{
    private ?StripeClient $client = null;

    public function createCheckoutSession(array $params): array
    {
        return $this->client()->checkout->sessions->create($params)->toArray();
    }

    public function createPortalSession(string $customerId, string $returnUrl): string
    {
        return $this->client()->billingPortal->sessions->create([
            'customer' => $customerId,
            'return_url' => $returnUrl,
        ])->url;
    }

    public function retrieveSubscription(string $subscriptionId): array
    {
        return $this->client()->subscriptions->retrieve($subscriptionId)->toArray();
    }

    public function updateSubscription(string $subscriptionId, array $params): array
    {
        return $this->client()->subscriptions->update($subscriptionId, $params)->toArray();
    }

    /**
     * Made on first use, so the app runs without Stripe keys until billing is used.
     */
    private function client(): StripeClient
    {
        return $this->client ??= new StripeClient((string) config('services.stripe.secret'));
    }
}

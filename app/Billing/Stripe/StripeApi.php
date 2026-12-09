<?php

namespace App\Billing\Stripe;

/**
 * The Stripe calls billing makes, as plain arrays. A seam so tests can stand
 * in for Stripe; webhook signatures are checked with Stripe's library directly.
 */
interface StripeApi
{
    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed> the Checkout Session (has "url")
     */
    public function createCheckoutSession(array $params): array;

    /**
     * The Customer Portal's URL for a customer.
     */
    public function createPortalSession(string $customerId, string $returnUrl): string;

    /**
     * @return array<string, mixed>
     */
    public function retrieveSubscription(string $subscriptionId): array;

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    public function updateSubscription(string $subscriptionId, array $params): array;
}

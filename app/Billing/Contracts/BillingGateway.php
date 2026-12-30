<?php

namespace App\Billing\Contracts;

use App\Billing\Models\Subscription;
use App\Billing\Plan;
use App\Enums\BillingInterval;
use App\Models\User;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A payment provider that bills subscriptions: Stripe (recurring at the
 * gateway) or SSLCommerz (an invoice per period, paid on its hosted page).
 */
interface BillingGateway
{
    /**
     * Start paying for a plan: the URL of the gateway's checkout page.
     */
    public function checkout(Subscription $subscription, Plan $plan, BillingInterval $interval, User $user): string;

    /**
     * Change the plan of a subscription that is being paid.
     */
    public function swap(Subscription $subscription, Plan $plan, BillingInterval $interval): void;

    /**
     * Stop renewing (access lasts until the paid period ends), or undo that
     * before the period ends.
     */
    public function setCancelAtPeriodEnd(Subscription $subscription, bool $cancel): void;

    /**
     * A notification from the gateway (Stripe webhook, SSLCommerz IPN).
     */
    public function handleWebhook(Request $request): Response;
}

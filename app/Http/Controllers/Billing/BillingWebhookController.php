<?php

namespace App\Http\Controllers\Billing;

use App\Billing\BillingService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * POST /billing/{gateway}/webhook: Stripe webhooks and SSLCommerz IPNs. Each
 * gateway checks what it receives (signature, validation API) itself.
 */
class BillingWebhookController
{
    public function __invoke(Request $request, string $gateway, BillingService $billing): Response
    {
        return $billing->gateway($gateway)->handleWebhook($request);
    }
}

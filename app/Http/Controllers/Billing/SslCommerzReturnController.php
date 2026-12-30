<?php

namespace App\Http\Controllers\Billing;

use App\Billing\BillingService;
use App\Billing\Gateways\SslCommerzGateway;
use App\Billing\Models\BillingInvoice;
use App\Models\Company;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Where SSLCommerz sends the browser after a payment attempt (a cross-site
 * POST, so without the session). A successful one is confirmed with the
 * validation API in case the IPN hasn't arrived; then back to the billing
 * page, whose query string tells the user how it went.
 */
class SslCommerzReturnController
{
    public function __invoke(Request $request, string $result, SslCommerzGateway $gateway): RedirectResponse
    {
        $transactionId = $request->string('tran_id')->toString();

        $invoice = $result === 'success'
            ? $gateway->confirm($request->string('val_id')->toString(), $transactionId)
            : BillingInvoice::forTransaction(Company::GATEWAY_SSLCOMMERZ, $transactionId);

        if ($invoice === null) {
            return redirect('/');
        }

        $outcome = match (true) {
            ! $invoice->isOpen() => 'success',
            $result === 'cancel' => 'cancelled',
            default => 'failed',
        };

        return redirect()->to(BillingService::returnUrl($invoice->company, ['payment' => $outcome]));
    }
}

<?php

namespace App\Http\Controllers;

use App\Enums\ShopPaymentStatus;
use App\Models\ShopPayment;
use App\Services\Shop\ShopPayments;
use App\Support\Tenancy\CurrentCompany;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Where SSLCommerz reports payments of the companies' online shops: its
 * server (the IPN) and the visitor's browser. Anyone can call these, so what
 * they say is only a reason to ask SSLCommerz.
 */
class ShopPaymentController extends Controller
{
    public function __construct(
        private readonly ShopPayments $payments,
        private readonly CurrentCompany $current,
    ) {}

    public function notify(Request $request): Response
    {
        $payment = $this->payment($request);
        $paid = $payment !== null && $this->confirm($payment, $request);

        return $paid ? response('OK') : response('Not validated.', 400);
    }

    /**
     * Back to the shop, which reads the order itself: result is only a hint.
     */
    public function comeBack(Request $request, string $result): RedirectResponse
    {
        $payment = $this->payment($request);

        if ($payment === null) {
            return redirect('/');
        }

        // Null: SSLCommerz can't be asked right now. The shop will check again.
        $paid = $result === 'success' ? $this->confirm($payment, $request) : false;

        return redirect()->away($payment->return_url.'?'.http_build_query([
            'order' => $payment->sales_order_id,
            'result' => match (true) {
                // Paid too late: the order is gone and the money goes back.
                $payment->status === ShopPaymentStatus::RefundDue => 'failed',
                $paid !== false => 'success',
                $result === 'cancel' => 'cancelled',
                default => 'failed',
            },
        ]));
    }

    private function payment(Request $request): ?ShopPayment
    {
        $id = $request->input('tran_id');

        return is_string($id) && $id !== '' ? ShopPayment::withoutCompanyScope()->where('transaction_id', $id)->first() : null;
    }

    private function confirm(ShopPayment $payment, Request $request): ?bool
    {
        $validationId = $request->input('val_id');

        return is_string($validationId) && $validationId !== ''
            ? $this->current->runAs($payment->company, fn (): ?bool => $this->payments->confirm($payment, $validationId))
            : false;
    }
}

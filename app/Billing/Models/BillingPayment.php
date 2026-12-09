<?php

namespace App\Billing\Models;

use App\Support\Money\MoneyCast;
use Brick\Money\Money;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Money received for a billing invoice, as the gateway reported it.
 *
 * @property int $id
 * @property int $company_id
 * @property int $billing_invoice_id
 * @property string $gateway
 * @property string $currency
 * @property Money $amount
 * @property string $gateway_transaction_id
 * @property array<string, mixed>|null $payload
 * @property Carbon $paid_at
 * @property-read BillingInvoice $invoice
 */
#[Fillable(['company_id', 'gateway', 'currency', 'amount', 'gateway_transaction_id', 'payload', 'paid_at'])]
class BillingPayment extends Model
{
    protected function casts(): array
    {
        return [
            'amount' => MoneyCast::class.':currency',
            'payload' => 'array',
            'paid_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<BillingInvoice, $this>
     */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(BillingInvoice::class, 'billing_invoice_id');
    }
}

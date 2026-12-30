<?php

namespace App\Billing\Models;

use App\Billing\Plan;
use App\Enums\BillingInterval;
use App\Enums\BillingInvoiceStatus;
use App\Models\Company;
use App\Support\Money\MoneyCast;
use Brick\Money\Money;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * What a company was billed for one period of a plan. Stripe invoices are
 * copied in from its webhooks; SSLCommerz invoices are issued here and paid
 * through its hosted checkout.
 *
 * @property int $id
 * @property int $company_id
 * @property int $subscription_id
 * @property string $number
 * @property string $plan
 * @property BillingInterval $interval
 * @property string $currency
 * @property Money $amount
 * @property BillingInvoiceStatus $status
 * @property Carbon|null $period_start
 * @property Carbon|null $period_end
 * @property Carbon|null $due_on
 * @property Carbon|null $paid_at
 * @property string $gateway
 * @property string|null $gateway_reference
 * @property-read Company $company
 * @property-read Subscription $subscription
 */
#[Fillable([
    'company_id', 'plan', 'interval', 'currency', 'amount', 'status', 'period_start', 'period_end',
    'due_on', 'paid_at', 'gateway', 'gateway_reference',
])]
class BillingInvoice extends Model
{
    protected function casts(): array
    {
        return [
            'interval' => BillingInterval::class,
            'status' => BillingInvoiceStatus::class,
            'amount' => MoneyCast::class.':currency',
            'period_start' => 'datetime',
            'period_end' => 'datetime',
            'due_on' => 'date',
            'paid_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // A temporary unique number until the id is known: "BI-000042".
        static::creating(function (BillingInvoice $invoice): void {
            $invoice->number ??= 'BI-TMP-'.bin2hex(random_bytes(8));
        });

        static::created(function (BillingInvoice $invoice): void {
            $invoice->forceFill(['number' => 'BI-'.str_pad((string) $invoice->id, 6, '0', STR_PAD_LEFT)])->saveQuietly();
        });
    }

    /**
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * @return BelongsTo<Subscription, $this>
     */
    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    /**
     * @return HasMany<BillingPayment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(BillingPayment::class);
    }

    /**
     * The invoice a gateway transaction or invoice id refers to.
     */
    public static function forTransaction(string $gateway, string $reference): ?self
    {
        return self::query()->where('gateway', $gateway)->where('gateway_reference', $reference)->first();
    }

    public function planLabel(): string
    {
        return Plan::find($this->plan)?->label() ?? $this->plan;
    }

    public function isOpen(): bool
    {
        return $this->status === BillingInvoiceStatus::Open;
    }
}

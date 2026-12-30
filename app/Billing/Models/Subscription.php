<?php

namespace App\Billing\Models;

use App\Billing\Plan;
use App\Enums\BillingInterval;
use App\Enums\BillingInvoiceStatus;
use App\Enums\SubscriptionStatus;
use App\Models\Company;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A company's subscription: on trial, then paid period by period through its
 * gateway. Whether the company may change data follows from the dates:
 *
 *   on trial      until trial_ends_at, with the trial plan
 *   paid          until current_period_end
 *   grace         grace_days more after an unpaid period (not after a trial or a cancellation)
 *   locked        after that: read-only until a payment comes in
 *
 * @property int $id
 * @property int $company_id
 * @property string $plan
 * @property BillingInterval $interval
 * @property string $gateway
 * @property SubscriptionStatus $status
 * @property Carbon|null $trial_ends_at
 * @property Carbon|null $current_period_start
 * @property Carbon|null $current_period_end
 * @property bool $cancel_at_period_end
 * @property Carbon|null $cancelled_at
 * @property string|null $next_plan
 * @property BillingInterval|null $next_interval
 * @property string|null $gateway_customer_id
 * @property string|null $gateway_subscription_id
 * @property-read Company $company
 */
#[Fillable([
    'plan', 'interval', 'gateway', 'status', 'trial_ends_at', 'current_period_start', 'current_period_end',
    'cancel_at_period_end', 'cancelled_at', 'next_plan', 'next_interval', 'gateway_customer_id', 'gateway_subscription_id',
])]
class Subscription extends Model
{
    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'interval' => 'month',
        'cancel_at_period_end' => false,
    ];

    protected function casts(): array
    {
        return [
            'interval' => BillingInterval::class,
            'next_interval' => BillingInterval::class,
            'status' => SubscriptionStatus::class,
            'trial_ends_at' => 'datetime',
            'current_period_start' => 'datetime',
            'current_period_end' => 'datetime',
            'cancelled_at' => 'datetime',
            'cancel_at_period_end' => 'boolean',
        ];
    }

    /**
     * A new company's free trial of the trial plan.
     */
    public static function startTrial(Company $company): self
    {
        return $company->subscription()->create([
            'plan' => (string) config('plans.trial_plan'),
            'gateway' => $company->billing_gateway,
            'status' => SubscriptionStatus::Trialing,
            'trial_ends_at' => now()->addDays((int) config('plans.trial_days')),
        ]);
    }

    /**
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * @return HasMany<BillingInvoice, $this>
     */
    public function invoices(): HasMany
    {
        return $this->hasMany(BillingInvoice::class);
    }

    /**
     * The plan whose limits and features apply now.
     */
    public function currentPlan(): Plan
    {
        return Plan::find($this->plan) ?? Plan::get((string) config('plans.trial_plan'));
    }

    /**
     * The currency the company is billed in: BDT through SSLCommerz, USD through Stripe.
     */
    public function currency(): string
    {
        return $this->gateway === Company::GATEWAY_SSLCOMMERZ ? 'BDT' : 'USD';
    }

    public function onTrial(): bool
    {
        return $this->status === SubscriptionStatus::Trialing && $this->trial_ends_at?->isFuture() === true;
    }

    /**
     * A paid period is running.
     */
    public function isPaid(): bool
    {
        return $this->status !== SubscriptionStatus::Trialing && $this->current_period_end?->isFuture() === true;
    }

    /**
     * When the grace after an unpaid period ends; null when there is none.
     */
    public function graceEndsAt(): ?Carbon
    {
        if ($this->status === SubscriptionStatus::Trialing || $this->status === SubscriptionStatus::Cancelled || $this->current_period_end === null) {
            return null;
        }

        return $this->current_period_end->copy()->addDays((int) config('plans.grace_days'));
    }

    public function inGrace(): bool
    {
        return ! $this->isPaid() && $this->graceEndsAt()?->isFuture() === true;
    }

    /**
     * Read-only: the trial is over, or the last paid period and its grace.
     */
    public function isLocked(): bool
    {
        return ! $this->onTrial() && ! $this->isPaid() && ! $this->inGrace();
    }

    /**
     * Choosing a plan changes this subscription (prorated at a recurring
     * gateway, or from the next renewal) instead of starting a new checkout.
     */
    public function changesInPlace(): bool
    {
        return $this->isRecurringAtGateway() || ($this->isPaid() && ! $this->cancel_at_period_end);
    }

    /**
     * Unpaid invoices are replaced by a new choice or dropped by a cancellation.
     */
    public function voidOpenInvoices(): void
    {
        $this->invoices()->where('status', BillingInvoiceStatus::Open)->update(['status' => BillingInvoiceStatus::Void]);
    }

    /**
     * Has a paid subscription the gateway renews (Stripe), so plan changes
     * go through the gateway instead of a new checkout.
     */
    public function isRecurringAtGateway(): bool
    {
        return $this->gateway === Company::GATEWAY_STRIPE
            && $this->gateway_subscription_id !== null
            && $this->status !== SubscriptionStatus::Cancelled;
    }
}

<?php

namespace App\Console\Commands;

use App\Billing\Gateways\SslCommerzGateway;
use App\Billing\Models\Subscription;
use App\Billing\Plan;
use App\Enums\BillingInvoiceStatus;
use App\Enums\SubscriptionStatus;
use App\Models\Company;
use App\Notifications\BillingInvoiceIssuedNotification;
use App\Support\Inventory\AlertRecipients;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Notification;

/**
 * Daily, for SSLCommerz (which can't renew by itself): issues the invoice
 * for the next period a few days before the paid one ends and tells the
 * company's billing managers; ends subscriptions cancelled at period end.
 * Stripe renews on its own and reports through its webhooks.
 */
#[Signature('billing:renewals')]
#[Description('Issue SSLCommerz renewal invoices and end subscriptions cancelled at period end')]
class BillingRenewalsCommand extends Command
{
    public function handle(): int
    {
        $issued = 0;

        $ended = Subscription::query()
            ->where('gateway', Company::GATEWAY_SSLCOMMERZ)
            ->whereIn('status', [SubscriptionStatus::Active, SubscriptionStatus::PastDue])
            ->where('cancel_at_period_end', true)
            ->where('current_period_end', '<', now())
            ->update(['status' => SubscriptionStatus::Cancelled, 'cancelled_at' => now()]);

        Subscription::query()
            ->with('company')
            ->where('gateway', Company::GATEWAY_SSLCOMMERZ)
            ->whereIn('status', [SubscriptionStatus::Active, SubscriptionStatus::PastDue])
            ->where('cancel_at_period_end', false)
            ->where('current_period_end', '<=', now()->addDays((int) config('plans.renewal_notice_days')))
            ->whereDoesntHave('invoices', fn ($invoices) => $invoices->where('status', BillingInvoiceStatus::Open))
            ->chunkById(200, function (Collection $subscriptions) use (&$issued): void {
                foreach ($subscriptions as $subscription) {
                    $company = $subscription->company;

                    if ($company->isSuspended()) {
                        continue;
                    }

                    $invoice = SslCommerzGateway::issueInvoice(
                        $subscription,
                        Plan::find((string) $subscription->next_plan) ?? $subscription->currentPlan(),
                        $subscription->next_interval ?? $subscription->interval,
                        $subscription->current_period_end?->toDateString(),
                    );

                    $invoice->setRelation('company', $company);
                    Notification::send(AlertRecipients::for($company, 'billing.manage'), new BillingInvoiceIssuedNotification($invoice));
                    $issued++;
                }
            });

        $this->info("Issued {$issued} renewal invoice(s); ended {$ended} cancelled subscription(s).");

        return self::SUCCESS;
    }
}

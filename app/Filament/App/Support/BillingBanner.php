<?php

namespace App\Filament\App\Support;

use App\Filament\App\Pages\ManageBilling;
use App\Models\Company;
use Filament\Facades\Filament;
use Illuminate\Contracts\View\View;

/**
 * A strip above each page when the bill needs attention: the trial ends
 * within a week, a payment is overdue (grace), or the company is read-only.
 */
final class BillingBanner
{
    private const int TRIAL_WARNING_DAYS = 7;

    public static function render(): ?View
    {
        $company = Filament::getTenant();

        if (! $company instanceof Company) {
            return null;
        }

        $subscription = $company->billing();
        $trialDays = $subscription->onTrial() ? max(1, (int) ceil(now()->diffInDays($subscription->trial_ends_at))) : null;

        [$color, $message] = match (true) {
            $trialDays !== null && $trialDays <= self::TRIAL_WARNING_DAYS => ['info', trans_choice('billing.banner.trial', $trialDays, ['days' => $trialDays])],
            $subscription->inGrace() => ['warning', __('billing.banner.grace', ['date' => $subscription->graceEndsAt()?->toFormattedDateString()])],
            $subscription->isLocked() => ['danger', __('billing.banner.locked')],
            default => [null, null],
        };

        if ($message === null) {
            return null;
        }

        return view('filament.app.billing-banner', [
            'color' => $color,
            'message' => $message,
            'url' => Tenant::allows('billing.manage') ? ManageBilling::getUrl() : null,
        ]);
    }
}

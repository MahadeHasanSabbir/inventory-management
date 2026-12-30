<?php

namespace App\Http\Controllers\Site;

use App\Billing\Plan;
use App\Enums\BillingInterval;
use App\Http\Requests\Site\StoreLeadRequest;
use App\Models\Lead;
use App\Support\Money\MoneyFormatter;
use App\Support\Security\UserAgent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The public site: landing page, pricing and the contact form.
 */
class SiteController
{
    public function home(): View
    {
        return view('site.home');
    }

    public function pricing(Request $request): View
    {
        // The currencies plans are priced in (config/plans.php): BDT through
        // SSLCommerz, USD through Stripe.
        $currencies = collect(Plan::all())->flatMap(fn (Plan $plan): array => $plan->currencies())->unique()->values()->all();
        $currency = strtoupper((string) $request->query('currency'));

        if (! in_array($currency, $currencies, true)) {
            $currency = app()->getLocale() === 'bn' ? 'BDT' : 'USD';
        }

        $plans = array_map(fn (Plan $plan): array => [
            'label' => $plan->label(),
            'monthly' => MoneyFormatter::format($plan->price($currency, BillingInterval::Month)),
            'yearly' => MoneyFormatter::format($plan->price($currency, BillingInterval::Year)),
            'limits' => collect(Plan::LIMITS)->mapWithKeys(fn (string $limit): array => [
                $limit => $plan->limit($limit),
            ])->all(),
            'features' => $plan->features(),
        ], Plan::all());

        return view('site.pricing', [
            'plans' => $plans,
            'currencies' => $currencies,
            'currency' => $currency,
            'trialDays' => (int) config('plans.trial_days'),
        ]);
    }

    public function contact(): View
    {
        return view('site.contact');
    }

    public function storeContact(StoreLeadRequest $request): RedirectResponse
    {
        Lead::query()->create([
            ...$request->safe()->only(['name', 'email', 'company_name', 'phone', 'message']),
            'locale' => app()->getLocale(),
            'ip_address' => $request->ip(),
            'user_agent' => UserAgent::forStorage($request->userAgent()),
        ]);

        return redirect()->route('site.contact')->with('status', __('site.contact.sent'));
    }
}

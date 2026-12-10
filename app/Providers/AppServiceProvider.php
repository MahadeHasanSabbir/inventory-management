<?php

namespace App\Providers;

use App\Billing\PlanLimits;
use App\Billing\Stripe\StripeApi;
use App\Billing\Stripe\StripeClientApi;
use App\Http\Api\ApiCompany;
use App\Support\Tenancy\CurrentCompany;
use App\Webhooks\WebhookDispatcher;
use App\Webhooks\WebhookTriggers;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(CurrentCompany::class);
        // Scoped, not shared: it tracks events waiting for the current request's (or job's) commit.
        $this->app->scoped(WebhookDispatcher::class);
        $this->app->singleton(StripeApi::class, StripeClientApi::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Lazy loading, silently discarded attributes and missing attributes are bugs.
        Model::shouldBeStrict(! $this->app->isProduction());

        // API requests per token per minute, as the company's plan allows.
        RateLimiter::for('api', function (Request $request): Limit {
            $company = ApiCompany::of($request);

            if ($company === null) {
                return Limit::perMinute(60)->by('api-ip:'.$request->ip());
            }

            return Limit::perMinute(PlanLimits::plan($company)->apiRequestsPerMinute())
                ->by('api-token:'.$company->currentAccessToken()->getKey());
        });

        WebhookTriggers::register();
    }
}

<?php

namespace App\Providers;

use App\Billing\Stripe\StripeApi;
use App\Billing\Stripe\StripeClientApi;
use App\Support\Tenancy\CurrentCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(CurrentCompany::class);
        $this->app->singleton(StripeApi::class, StripeClientApi::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Lazy loading, silently discarded attributes and missing attributes are bugs.
        Model::shouldBeStrict(! $this->app->isProduction());
    }
}

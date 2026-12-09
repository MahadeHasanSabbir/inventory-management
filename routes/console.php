<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Each company gets its digest at 08:00 in its own timezone.
Schedule::command('inventory:send-digests')->hourly()->withoutOverlapping();

// Demand forecast and reorder suggestions, rebuilt overnight.
Schedule::command('inventory:compute-metrics')->dailyAt('01:30')->withoutOverlapping();

// SSLCommerz renewal invoices (Stripe renews by itself).
Schedule::command('billing:renewals')->dailyAt('06:00')->withoutOverlapping();

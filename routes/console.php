<?php

use App\Models\Activity;
use App\Models\BlockedIp;
use App\Models\LoginEvent;
use App\Models\SystemSample;
use App\Models\WebhookDelivery;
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

// Online orders nobody paid for in time give their stock back.
Schedule::command('shop:expire-orders')->everyMinute()->withoutOverlapping(10);

// So do cash orders nobody packed in the days their shop allows.
Schedule::command('shop:cancel-unpacked')->hourly()->withoutOverlapping(30);

// Numbers and signs of life for the admin panel's system health page.
Schedule::command('app:record-health', ['--scheduled'])->everyMinute()->withoutOverlapping(5);

// Old webhook delivery logs (config webhooks.retention_days), audit entries
// (activitylog.clean_after_days), sign-in records (security.login_events_retention_days),
// expired IP blocks and health samples (monitoring.retention_days).
Schedule::command('model:prune', ['--model' => [WebhookDelivery::class, Activity::class, LoginEvent::class, BlockedIp::class, SystemSample::class]])->daily()->withoutOverlapping();

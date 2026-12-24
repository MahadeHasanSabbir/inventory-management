<?php

/*
| The admin panel's system health page (App\Support\Monitoring). The numbers
| come from app:record-health, which the scheduler runs every minute.
*/

return [
    'retention_days' => (int) env('MONITORING_RETENTION_DAYS', 7),

    // Percent of CPU, memory or disk in use.
    'usage' => ['warning' => 80, 'critical' => 90],

    // Slower than this, a trivial database query is a warning.
    'database_warning_ms' => 100,

    // Percent of the allowed database connections in use.
    'connections_warning' => 80,

    // Minutes without a sign of life before the scheduler or queue worker counts as stopped.
    'heartbeat_minutes' => 5,

    // Minutes the oldest job may wait before the queue counts as behind.
    'queue_wait_minutes' => 10,

    // Email about problems (App\Support\Monitoring\HealthAlerts).
    'alerts' => [
        'enabled' => (bool) env('MONITORING_ALERTS', true),

        // Who gets them, separated by commas. Empty: every super admin.
        'emails' => array_values(array_filter(array_map(trim(...), explode(',', (string) env('MONITORING_ALERT_EMAILS', ''))))),

        // Minutes a problem must last before the email, and stay away before the all-clear.
        'after_minutes' => (int) env('MONITORING_ALERT_AFTER_MINUTES', 5),

        // Hours until an email about a problem that is still there.
        'remind_hours' => 24,

        // Minutes to wait after an email could not be sent.
        'retry_minutes' => 15,
    ],
];

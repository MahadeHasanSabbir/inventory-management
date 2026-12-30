<?php

return [
    'title' => 'System health',
    'measure' => 'Measure now',
    'measured' => 'New measurements taken.',
    'not_measured' => 'CPU and memory could not be measured. See the latest errors.',
    'checks_title' => 'Checks',

    'status' => [
        'ok' => 'OK',
        'warning' => 'Warning',
        'critical' => 'Critical',
    ],

    'stats' => [
        'of' => ':used of :total',
        'unknown' => 'Not measured yet',
        'jobs' => 'Jobs waiting',
        'jobs_hint' => 'In the queue',
        'failed_logins' => 'Failed sign-ins',
        'failed_logins_hint' => 'Last 24 hours',
        'blocked' => 'Blocked addresses',
        'blocked_hint' => 'Right now',
    ],

    'chart' => [
        'title' => 'CPU and memory',
        'description' => 'Percent in use, on average. Times are in :timezone. A gap means nothing was measured.',
        'hour' => 'Last hour',
        'day' => 'Last 24 hours',
        'week' => 'Last 7 days',
    ],

    'checks' => [
        'database' => 'Database',
        'cache' => 'Cache',
        'storage' => 'Storage folders',
        'scheduler' => 'Scheduler',
        'worker' => 'Queue worker',
        'queue' => 'Queue',
        'failed_jobs' => 'Failed jobs',
        'configuration' => 'Configuration',
        'cpu' => 'CPU',
        'memory' => 'Memory',
        'disk' => 'Disk',
    ],

    'details' => [
        'database' => ':ms ms · :used of :allowed connections',
        'cache_failed' => 'A value could not be written and read back.',
        'writable' => 'Writable',
        'not_writable' => 'Not writable: :paths',
        'never' => 'Never seen. Is it running?',
        'last_seen' => 'Last seen :time',
        'worker_unknown' => 'Unknown while the scheduler is not running.',
        'waiting' => '{0} No jobs waiting|{1} :count job waiting|[2,*] :count jobs waiting',
        'oldest' => 'the oldest since :time',
        'failed' => '{0} None|{1} :count failed job|[2,*] :count failed jobs',
        'environment' => 'Environment: :name',
        'usage' => ':percent in use',
    ],

    'problems' => [
        'debug' => 'APP_DEBUG is on: errors show code and secrets to visitors.',
        'https' => 'APP_URL does not start with https://.',
        'mail' => 'Mail is only written to the log (MAIL_MAILER).',
        'opcache' => 'OPcache is off, so every request is slower.',
        'proxy' => 'Requests come through a proxy that is not in TRUSTED_PROXIES, so every visitor seems to have the same address.',
        'migrations' => 'Migrations are waiting: run php artisan migrate.',
    ],

    'alerts' => [
        'subject' => [
            'problem' => '[:app] Problem: :checks',
            'fixed' => '[:app] Fixed: :checks',
            'test' => '[:app] Test alert',
        ],
        'greeting' => [
            'problem' => 'Something needs your attention',
            'fixed' => 'All clear',
            'test' => 'Alerts work',
        ],
        'test_line' => 'This is a test. When something on the platform breaks, the email about it comes to this address.',
        'fixed_line' => 'Working again: :checks.',
        'open' => 'Open system health',
        'server' => 'Server :server, :time.',
        'send_test' => 'Test alert email',
        'recipients' => 'Problems are emailed to: :emails. Send them a test now?',
        'recipients_off' => 'Alerts are turned off (MONITORING_ALERTS). A test goes to: :emails.',
        'sent' => 'Test sent. Check the inbox, and the spam folder.',
        'logged' => 'Written to the log only: no mail service is set up (MAIL_MAILER).',
        'not_sent' => 'The email could not be sent. See the latest errors.',
    ],

    'failed_jobs' => [
        'title' => 'Failed jobs',
        'none' => 'No failed jobs',
        'job' => 'Job',
        'queue' => 'Queue',
        'failed_at' => 'Failed',
        'retry' => 'Retry',
        'retry_all' => 'Retry all',
        'forget' => 'Delete',
        'done' => [
            'retry' => 'Back in the queue.',
            'forget' => 'The failed job is deleted.',
        ],
    ],

    'errors' => [
        'title' => 'Latest errors',
        'description' => 'From the application log. The full details are in storage/logs on the server.',
        'none' => 'No errors in the log.',
    ],

    'versions' => [
        'title' => 'Versions',
        'app' => 'Environment',
        'php' => 'PHP',
        'laravel' => 'Laravel',
        'database' => 'Database',
        'server' => 'Server',
        'os' => 'Operating system',
        'cache' => 'Cache driver',
        'queue' => 'Queue driver',
    ],
];

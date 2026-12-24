<?php

/*
|--------------------------------------------------------------------------
| Security hardening
|--------------------------------------------------------------------------
|
| Response headers added by App\Http\Middleware\SecurityHeaders, and how
| long sign-in records are kept.
|
*/

return [
    'login_events_retention_days' => (int) env('LOGIN_EVENTS_RETENTION_DAYS', 180),

    // Failed sign-ins for one email, from anywhere, before it is locked out.
    'lockout' => [
        'max_attempts' => (int) env('LOGIN_LOCKOUT_ATTEMPTS', 10),
        'decay_seconds' => (int) env('LOGIN_LOCKOUT_SECONDS', 900),
    ],

    // Failed API tokens one address may send per minute (401) before it gets 429.
    'api_failed_tokens_per_minute' => (int) env('API_FAILED_TOKENS_PER_MINUTE', 10),

    // Blocked addresses (App\Support\Security\IpBlocklist). Admins block in the
    // admin panel; attacks are blocked automatically for a while.
    'ip_block' => [
        'automatic' => (bool) env('IP_BLOCK_AUTOMATIC', true),
        'minutes' => (int) env('IP_BLOCK_MINUTES', 60),

        // Attempts from one address within the window before it is blocked.
        'window_seconds' => 600,
        'attempts' => [
            'login' => (int) env('IP_BLOCK_FAILED_LOGINS', 20),
            'api' => (int) env('IP_BLOCK_FAILED_API_TOKENS', 30),
            'probe' => (int) env('IP_BLOCK_PROBES', 5),
        ],

        // Never blocked: addresses or ranges, separated by commas (your office, a monitor).
        'never' => array_values(array_filter(array_map(trim(...), explode(',', (string) env('IP_BLOCK_NEVER', ''))))),

        // Paths only vulnerability scanners ask for; this app has none of them.
        'probe_paths' => [
            '.env*', '*/.env*', '.git/*', '.aws/*', '.ssh/*',
            'wp-login.php', 'wp-admin*', 'wp-content/*', 'wp-includes/*', 'xmlrpc.php',
            'phpmyadmin*', 'pma/*', 'adminer.php', 'phpinfo.php', 'vendor/phpunit/*',
            'cgi-bin/*', 'actuator/*', 'boaform/*',
        ],
    ],

    'headers' => [
        'enabled' => (bool) env('SECURITY_HEADERS_ENABLED', true),

        // Sent only over HTTPS in production.
        'hsts' => 'max-age=31536000; includeSubDomains',

        // Report-only lets a new policy be tried without breaking pages.
        'csp_report_only' => (bool) env('CSP_REPORT_ONLY', false),

        // Livewire, Alpine and Filament evaluate inline scripts and
        // expressions, which needs 'unsafe-inline' and 'unsafe-eval'. The
        // policy still pins every source to this site plus the services
        // listed here. The Vite dev server is added automatically in local.
        'csp' => [
            'default-src' => ["'self'"],
            'script-src' => ["'self'", "'unsafe-inline'", "'unsafe-eval'"],
            'style-src' => ["'self'", "'unsafe-inline'"],
            'img-src' => ["'self'", 'data:', 'blob:', 'https://ui-avatars.com'],
            'font-src' => ["'self'", 'data:'],
            'connect-src' => ["'self'"],
            'media-src' => ["'self'", 'blob:'],
            'worker-src' => ["'self'", 'blob:'],
            'frame-src' => ["'self'"],
            'frame-ancestors' => ["'self'"],
            'form-action' => ["'self'", 'https://checkout.stripe.com', 'https://billing.stripe.com', 'https://*.sslcommerz.com'],
            'base-uri' => ["'self'"],
            'object-src' => ["'none'"],
        ],

        // Extra sources for some pages, by path pattern: the API docs load
        // their scripts, styles and fonts from public CDNs.
        'csp_paths' => [
            'docs/api*' => [
                'script-src' => ['https://cdn.jsdelivr.net', 'https://cdnjs.cloudflare.com', 'https://unpkg.com'],
                'style-src' => ['https://fonts.googleapis.com', 'https://unpkg.com'],
                'font-src' => ['https://fonts.gstatic.com'],
            ],
        ],
    ],
];

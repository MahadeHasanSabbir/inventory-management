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

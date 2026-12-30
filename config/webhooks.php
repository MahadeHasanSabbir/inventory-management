<?php

/*
|--------------------------------------------------------------------------
| Outbound webhooks
|--------------------------------------------------------------------------
|
| Companies on a plan with the "webhooks" feature register endpoints that
| receive stock.changed, product.updated and order.status_changed events,
| signed with HMAC-SHA256 (see App\Webhooks\WebhookSignature).
|
*/

return [
    // Endpoints must use https unless this is on (local development only).
    'allow_http' => (bool) env('WEBHOOKS_ALLOW_HTTP', false),

    // Endpoints may not point at private, loopback or reserved addresses
    // (this server's own network) unless this is on (local development only).
    'allow_private_hosts' => (bool) env('WEBHOOKS_ALLOW_PRIVATE_HOSTS', false),

    // Seconds to wait for an endpoint to answer.
    'timeout' => 10,

    // Attempts per delivery, and seconds to wait before each retry.
    'max_attempts' => 8,
    'backoff' => [60, 300, 900, 1800, 3600, 7200, 14400],

    // Delivery logs older than this are pruned (php artisan model:prune).
    'retention_days' => 30,
];

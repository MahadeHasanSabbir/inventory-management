<?php

return [
    // The load balancer or CDN in front of the app: addresses or ranges separated
    // by commas, or * when nothing else can reach the server. Without it every
    // visitor seems to come from the proxy, which breaks per-address limits,
    // IP blocking and https links. Empty when there is no proxy.
    'proxies' => env('TRUSTED_PROXIES') ?: null,
];

<?php

namespace App\Webhooks;

/**
 * Signs webhook bodies the way receivers verify them:
 *
 *   X-Webhook-Signature: t=<unix time>,v1=<hex HMAC-SHA256 of "<t>.<raw body>" with the endpoint secret>
 *
 * Receivers should recompute v1, compare in constant time, and refuse old
 * timestamps (e.g. over 5 minutes) to stop replays.
 */
final class WebhookSignature
{
    public const string HEADER = 'X-Webhook-Signature';

    public static function header(string $secret, int $timestamp, string $body): string
    {
        return 't='.$timestamp.',v1='.self::hmac($secret, $timestamp, $body);
    }

    public static function verify(string $secret, string $header, string $body, int $tolerance = 300, ?int $now = null): bool
    {
        $parts = [];

        foreach (explode(',', $header) as $part) {
            [$key, $value] = array_pad(explode('=', trim($part), 2), 2, '');
            $parts[$key] = $value;
        }

        $timestamp = (int) ($parts['t'] ?? 0);

        if ($timestamp <= 0 || abs(($now ?? time()) - $timestamp) > $tolerance) {
            return false;
        }

        return hash_equals(self::hmac($secret, $timestamp, $body), $parts['v1'] ?? '');
    }

    private static function hmac(string $secret, int $timestamp, string $body): string
    {
        return hash_hmac('sha256', $timestamp.'.'.$body, $secret);
    }
}

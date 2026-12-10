<?php

namespace App\Webhooks;

use Closure;

/**
 * Keeps webhooks from being aimed at this server's own network (SSRF).
 *
 * A URL must be https (http only when allowed for local development) and its
 * host must resolve only to public addresses. Checked when an endpoint is
 * saved and again before every delivery, which then connects to the address
 * checked here (so DNS cannot change in between).
 */
final class WebhookUrlGuard
{
    /**
     * @var (Closure(string): list<string>)|null
     */
    private static ?Closure $resolver = null;

    /**
     * Replace DNS lookups (tests).
     *
     * @param  (Closure(string): list<string>)|null  $resolver  host => IP addresses
     */
    public static function resolveUsing(?Closure $resolver): void
    {
        self::$resolver = $resolver;
    }

    /**
     * The address to connect to.
     *
     * @throws UnsafeWebhookUrl
     */
    public static function check(string $url): string
    {
        $parts = parse_url($url);
        $scheme = strtolower($parts['scheme'] ?? '');
        $host = $parts['host'] ?? '';

        if ($scheme !== 'https' && ! ($scheme === 'http' && config('webhooks.allow_http'))) {
            throw UnsafeWebhookUrl::because('https_required');
        }

        if ($host === '' || isset($parts['user']) || isset($parts['pass'])) {
            throw UnsafeWebhookUrl::because('invalid');
        }

        $host = trim($host, '[]');
        $addresses = filter_var($host, FILTER_VALIDATE_IP) !== false ? [$host] : self::resolve($host);

        if ($addresses === []) {
            throw UnsafeWebhookUrl::because('unresolvable');
        }

        if (! config('webhooks.allow_private_hosts')) {
            foreach ($addresses as $address) {
                if (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE) === false) {
                    throw UnsafeWebhookUrl::because('private');
                }
            }
        }

        return $addresses[0];
    }

    /**
     * The reason a URL is refused, or null when it is fine.
     */
    public static function problem(string $url): ?string
    {
        try {
            self::check($url);

            return null;
        } catch (UnsafeWebhookUrl $e) {
            return $e->getMessage();
        }
    }

    /**
     * @return list<string>
     */
    private static function resolve(string $host): array
    {
        if (self::$resolver !== null) {
            return (self::$resolver)($host);
        }

        $addresses = gethostbynamel($host) ?: [];

        foreach (@dns_get_record($host, DNS_AAAA) ?: [] as $record) {
            if (isset($record['ipv6'])) {
                $addresses[] = $record['ipv6'];
            }
        }

        return array_values(array_unique($addresses));
    }
}

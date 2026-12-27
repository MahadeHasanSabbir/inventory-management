<?php

namespace App\Webhooks;

use Closure;
use Symfony\Component\HttpFoundation\IpUtils;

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
        $isAddress = filter_var($host, FILTER_VALIDATE_IP) !== false;

        // curl rewrites other names ("bücher", "%61") before looking them up, and would then not
        // connect to the address checked here.
        if (! $isAddress && preg_match('/\A[a-z0-9._-]+\z/i', $host) !== 1) {
            throw UnsafeWebhookUrl::because('host_characters');
        }

        $addresses = $isAddress ? [$host] : self::resolve($host);

        if ($addresses === []) {
            throw UnsafeWebhookUrl::because('unresolvable');
        }

        if (! config('webhooks.allow_private_hosts')) {
            foreach ($addresses as $address) {
                if (! self::isPublic($address)) {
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
     * PHP's "global range" lets through multicast and the NAT64 ranges, where
     * an IPv6 address stands for an IPv4 one. The well-known NAT64 prefix is
     * judged by the IPv4 address inside it, because on an IPv6-only network
     * every IPv4 host resolves to one.
     */
    private static function isPublic(string $address): bool
    {
        if (IpUtils::checkIp($address, '64:ff9b::/96')) {
            $address = (string) inet_ntop(substr((string) inet_pton($address), -4));
        }

        return filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE) !== false
            && ! IpUtils::checkIp($address, ['64:ff9b:1::/48', '224.0.0.0/4', 'ff00::/8']);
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

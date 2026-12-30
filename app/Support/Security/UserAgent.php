<?php

namespace App\Support\Security;

use Illuminate\Support\Str;

/**
 * A short "Browser on OS" description of a user agent, for session and
 * sign-in lists. Deliberately rough: it names, it doesn't fingerprint.
 */
final class UserAgent
{
    /**
     * Width of the user_agent columns (login_events, leads).
     */
    public const int MAX_LENGTH = 500;

    private const array BROWSERS = [
        'Edg/' => 'Edge',
        'OPR/' => 'Opera',
        'SamsungBrowser/' => 'Samsung Internet',
        'Firefox/' => 'Firefox',
        'FxiOS/' => 'Firefox',
        'CriOS/' => 'Chrome',
        'Chrome/' => 'Chrome',
        'Safari/' => 'Safari',
    ];

    private const array PLATFORMS = [
        'Android' => 'Android',
        'iPhone' => 'iOS',
        'iPad' => 'iPadOS',
        'Windows' => 'Windows',
        'Mac OS X' => 'macOS',
        'CrOS' => 'ChromeOS',
        'Linux' => 'Linux',
    ];

    public static function describe(?string $agent): string
    {
        if ($agent === null || $agent === '') {
            return __('security.sessions.unknown_device');
        }

        $browser = self::first(self::BROWSERS, $agent);
        $platform = self::first(self::PLATFORMS, $agent);

        return match (true) {
            $browser !== null && $platform !== null => __('security.sessions.device', ['browser' => $browser, 'platform' => $platform]),
            default => $browser ?? $platform ?? __('security.sessions.unknown_device'),
        };
    }

    /**
     * The agent cut to fit its column.
     */
    public static function forStorage(?string $agent): ?string
    {
        return $agent === null ? null : Str::limit($agent, self::MAX_LENGTH, '');
    }

    /**
     * @param  array<string, string>  $needles
     */
    private static function first(array $needles, string $agent): ?string
    {
        foreach ($needles as $needle => $name) {
            if (str_contains($agent, $needle)) {
                return $name;
            }
        }

        return null;
    }
}

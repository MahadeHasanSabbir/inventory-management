<?php

namespace App\Support\Security;

use App\Enums\IpBlockReason;
use App\Models\BlockedIp;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * Which addresses the site refuses.
 *
 * - A manual block (admin panel) refuses every request from the address.
 * - An automatic one follows repeated attacks and only refuses guests: many
 *   shops share one address (mobile networks), so people who are signed in
 *   and valid API tokens keep working.
 *
 * IPv6 is counted and blocked per /64, the least one customer gets.
 */
final class IpBlocklist
{
    private const string CACHE_KEY = 'security.manual-ip-blocks';

    /**
     * Stop a request from a blocked address. $guest: it comes from someone who
     * is not signed in and has no valid token.
     *
     * @throws IpBlocked
     */
    public static function refuse(?string $ip, bool $guest): void
    {
        if (self::isBlocked($ip, $guest)) {
            throw new IpBlocked;
        }
    }

    public static function isBlocked(?string $ip, bool $guest): bool
    {
        $ip = self::normalise($ip);

        if ($ip === null || self::isNeverBlocked($ip)) {
            return false;
        }

        foreach (self::manual() as $address => $until) {
            // The list is cached, so a block may have ended since.
            if (($until === null || $until > now()->getTimestamp()) && IpUtils::checkIp($ip, $address)) {
                return true;
            }
        }

        return $guest && self::hasActiveBlock(self::network($ip));
    }

    /**
     * Block an address or range until $until (null: until lifted), replacing any block it is under.
     */
    public static function block(string $address, ?CarbonInterface $until = null, ?string $note = null, ?User $by = null): BlockedIp
    {
        return BlockedIp::query()->updateOrCreate(['address' => self::normalise($address) ?? trim($address)], [
            'reason' => IpBlockReason::Manual,
            'note' => $note,
            'blocked_until' => $until,
            'blocked_by' => $by?->id,
        ]);
    }

    /**
     * Lift every block that covers an address, ranges included.
     *
     * @return Collection<int, BlockedIp> the lifted blocks
     */
    public static function unblock(string $ip): Collection
    {
        $blocks = BlockedIp::whereActive(BlockedIp::query())->get()
            ->filter(fn (BlockedIp $block): bool => IpUtils::checkIp($ip, $block->address))
            ->each(fn (BlockedIp $block) => $block->delete());
        self::forget();

        return $blocks;
    }

    /**
     * Count an attack from an address, and block it once there are too many.
     */
    public static function strike(IpBlockReason $reason, ?string $ip): void
    {
        $ip = self::normalise($ip);

        // A private address is this machine or our own proxy: blocking it would shut everyone out.
        if ($ip === null || ! config('security.ip_block.automatic') || self::isNeverBlocked($ip)
            || filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE) === false) {
            return;
        }

        $address = self::network($ip);

        if (self::hasActiveBlock($address)) {
            return;
        }

        $key = "ip-strikes:{$reason->value}:{$address}";

        if (RateLimiter::hit($key, config('security.ip_block.window_seconds')) < config("security.ip_block.attempts.{$reason->value}")) {
            return;
        }

        RateLimiter::clear($key);

        $block = BlockedIp::query()->updateOrCreate(['address' => $address], [
            'reason' => $reason,
            'note' => null,
            'blocked_until' => now()->addMinutes(config('security.ip_block.minutes')),
            'blocked_by' => null,
        ]);

        Log::warning('Blocked an address after repeated attacks.', [
            'address' => $address,
            'reason' => $reason->value,
            'until' => $block->blocked_until?->toIso8601String(),
        ]);
    }

    /**
     * What counts as one visitor: the address, or its /64 network for IPv6.
     */
    public static function network(string $ip): string
    {
        $packed = @inet_pton($ip);

        if ($packed === false || strlen($packed) === 4) {
            return $ip;
        }

        return inet_ntop(substr($packed, 0, 8).str_repeat("\0", 8)).'/64';
    }

    /**
     * Read the list again (a block was added, changed or lifted).
     */
    public static function forget(): void
    {
        Cache::memo()->forget(self::CACHE_KEY);
    }

    /**
     * The address in its usual spelling, or null when it is not a single address.
     */
    private static function normalise(?string $ip): ?string
    {
        $packed = $ip === null ? false : @inet_pton($ip);

        return $packed === false ? null : (string) inet_ntop($packed);
    }

    private static function isNeverBlocked(string $ip): bool
    {
        return IpUtils::checkIp($ip, config('security.ip_block.never'));
    }

    private static function hasActiveBlock(string $address): bool
    {
        return BlockedIp::whereActive(BlockedIp::query())->where('address', $address)->exists();
    }

    /**
     * The manual blocks and when they end. Needed on every request, so cached
     * for a few minutes. Automatic ones are looked up one by one instead,
     * because attackers decide how many there are.
     *
     * @return array<string, int|null>
     */
    private static function manual(): array
    {
        return Cache::memo()->remember(self::CACHE_KEY, 300, fn (): array => BlockedIp::whereActive(BlockedIp::query())
            ->where('reason', IpBlockReason::Manual)
            ->get(['address', 'blocked_until'])
            ->mapWithKeys(fn (BlockedIp $block): array => [$block->address => $block->blocked_until?->getTimestamp()])
            ->all());
    }
}

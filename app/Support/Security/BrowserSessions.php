<?php

namespace App\Support\Security;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * A user's signed-in browsers, read from the database session store, and
 * signing out all but the current one.
 */
final class BrowserSessions
{
    /**
     * Only the database session driver can list sessions.
     */
    public static function available(): bool
    {
        return config('session.driver') === 'database';
    }

    /**
     * @return list<array{device: string, ip: ?string, last_active: Carbon, current: bool}>
     */
    public static function for(User $user, string $currentId): array
    {
        if (! self::available()) {
            return [];
        }

        return self::table()
            ->where('user_id', $user->getKey())
            ->orderByDesc('last_activity')
            ->limit(20)
            ->get(['id', 'ip_address', 'user_agent', 'last_activity'])
            ->map(fn (object $session): array => [
                'device' => UserAgent::describe($session->user_agent),
                'ip' => $session->ip_address,
                'last_active' => Carbon::createFromTimestamp($session->last_activity),
                'current' => $session->id === $currentId,
            ])
            ->all();
    }

    /**
     * Signs the user out everywhere else. Re-hashing the password (Laravel's
     * logoutOtherDevices) ends sessions in any store, through the
     * AuthenticateSession middleware; the database rows go too.
     */
    public static function logoutOthers(User $user, string $password, string $currentId): void
    {
        Auth::logoutOtherDevices($password);

        if (self::available()) {
            self::table()
                ->where('user_id', $user->getKey())
                ->where('id', '!=', $currentId)
                ->delete();
        }
    }

    private static function table(): Builder
    {
        return DB::connection(config('session.connection'))->table(config('session.table', 'sessions'));
    }
}

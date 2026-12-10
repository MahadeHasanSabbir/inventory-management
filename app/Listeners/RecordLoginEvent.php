<?php

namespace App\Listeners;

use App\Enums\LoginEventType;
use App\Events\LoginLockedOut;
use App\Models\LoginEvent;
use App\Models\User;
use App\Support\Security\UserAgent;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Writes login_events for the session guard: sign-ins, failed attempts,
 * sign-outs and lockouts. API tokens don't sign in, so they never appear.
 */
class RecordLoginEvent
{
    public function __construct(private readonly Request $request) {}

    public function handleLogin(Login $event): void
    {
        $this->record(LoginEventType::Login, $event->user);
    }

    public function handleFailed(Failed $event): void
    {
        $email = $event->credentials['email'] ?? null;

        $this->record(LoginEventType::Failed, $event->user, is_string($email) ? $email : null);
    }

    public function handleLogout(Logout $event): void
    {
        $this->record(LoginEventType::Logout, $event->user);
    }

    public function handleLoginLockedOut(LoginLockedOut $event): void
    {
        $this->record(LoginEventType::Lockout, null, $event->email);
    }

    private function record(LoginEventType $type, ?Authenticatable $user, ?string $email = null): void
    {
        $user = $user instanceof User ? $user : null;

        LoginEvent::query()->create([
            'user_id' => $user?->id,
            'email' => Str::limit(Str::lower($user->email ?? (string) $email), 255, '') ?: null,
            'event' => $type,
            'ip_address' => $this->request->ip(),
            'user_agent' => UserAgent::forStorage($this->request->userAgent()),
        ]);
    }
}

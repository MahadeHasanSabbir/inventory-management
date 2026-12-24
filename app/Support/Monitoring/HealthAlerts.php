<?php

namespace App\Support\Monitoring;

use App\Enums\HealthStatus;
use App\Models\User;
use App\Notifications\SystemHealthNotification;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * Emails the people who run the platform when a check stays critical (or a
 * job failed), again every day while it lasts, and once it is fixed. Short
 * spikes and flapping send nothing.
 *
 * Sent directly, not through the queue, which may be what is broken. A server,
 * database or scheduler that is down can't report itself: that needs an
 * outside monitor on /up.
 *
 * @phpstan-type Alert array{since: int, notified: int|null, fine_since: int|null}
 */
final class HealthAlerts
{
    private const string STATE_KEY = 'monitoring.alerts';

    private const string PAUSE_KEY = 'monitoring.alerts.paused';

    public function __construct(private readonly HealthChecks $checks) {}

    /**
     * Compare the checks with what was already reported. Run every minute.
     */
    public function check(): void
    {
        if (! config('monitoring.alerts.enabled')) {
            return;
        }

        $now = now()->getTimestamp();
        $patience = config('monitoring.alerts.after_minutes') * 60;
        $reminder = config('monitoring.alerts.remind_hours') * 3600;

        /** @var array<string, Alert> $state */
        $state = Cache::get(self::STATE_KEY, []);
        $problems = $fixed = [];

        foreach ([...$this->checks->run(), ...$this->checks->usage()] as $check) {
            $alert = $state[$check->name] ?? null;

            if ($this->isAlarming($check)) {
                $alert = ['since' => $alert['since'] ?? $now, 'notified' => $alert['notified'] ?? null, 'fine_since' => null];
                $state[$check->name] = $alert;

                if ($alert['notified'] === null ? $now - $alert['since'] >= $patience : $now - $alert['notified'] >= $reminder) {
                    $problems[] = $check;
                }
            } elseif ($alert !== null && $alert['notified'] === null) {
                // Over before anyone was told.
                unset($state[$check->name]);
            } elseif ($alert !== null) {
                $state[$check->name]['fine_since'] = $fineSince = $alert['fine_since'] ?? $now;

                if ($now - $fineSince >= $patience) {
                    $fixed[] = $check;
                }
            }
        }

        if (($problems !== [] || $fixed !== []) && ! Cache::has(self::PAUSE_KEY)) {
            if ($this->send(new SystemHealthNotification($problems, $fixed)) > 0) {
                foreach ($problems as $check) {
                    $state[$check->name]['notified'] = $now;
                }

                foreach ($fixed as $check) {
                    unset($state[$check->name]);
                }
            } else {
                // Tried again later: a mail server that hangs would hold up the scheduler every minute.
                Cache::put(self::PAUSE_KEY, true, now()->addMinutes(config('monitoring.alerts.retry_minutes')));
            }
        }

        Cache::put(self::STATE_KEY, $state, now()->addMonth());
    }

    /**
     * Prove that alerts arrive. Returns how many emails were handed over.
     */
    public function sendTest(): int
    {
        return $this->send(new SystemHealthNotification);
    }

    /**
     * @return list<string>
     */
    public function recipients(): array
    {
        return config('monitoring.alerts.emails')
            ?: User::query()->where('is_super_admin', true)->orderBy('id')->pluck('email')->values()->all();
    }

    private function isAlarming(HealthCheck $check): bool
    {
        return $check->status === HealthStatus::Critical
            || ($check->alertOnWarning && $check->status === HealthStatus::Warning);
    }

    /**
     * One email each, so a bad address doesn't stop the others.
     */
    private function send(SystemHealthNotification $notification): int
    {
        $sent = 0;

        foreach ($this->recipients() as $email) {
            try {
                // In the platform's language, like the details of the checks.
                Notification::route('mail', $email)->notifyNow((clone $notification)->locale(config('app.locale')));
                $sent++;
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        return $sent;
    }
}

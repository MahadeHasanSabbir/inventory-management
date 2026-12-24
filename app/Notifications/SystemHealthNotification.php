<?php

namespace App\Notifications;

use App\Support\Monitoring\HealthCheck;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * What is wrong with the platform and what was fixed (see HealthAlerts), or a
 * test when there is neither. Deliberately not queued.
 */
class SystemHealthNotification extends Notification
{
    /**
     * @param  list<HealthCheck>  $problems
     * @param  list<HealthCheck>  $fixed
     */
    public function __construct(
        public readonly array $problems = [],
        public readonly array $fixed = [],
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $kind = match (true) {
            $this->problems !== [] => 'problem',
            $this->fixed !== [] => 'fixed',
            default => 'test',
        };

        $mail = (new MailMessage)
            ->subject(__("monitoring.alerts.subject.{$kind}", [
                'app' => config('app.name'),
                'checks' => implode(', ', array_map($this->label(...), $this->problems ?: $this->fixed)),
            ]))
            ->greeting(__("monitoring.alerts.greeting.{$kind}"));

        if ($kind === 'problem') {
            $mail->error();
        }

        if ($kind === 'test') {
            $mail->line(__('monitoring.alerts.test_line'));
        }

        foreach ($this->problems as $check) {
            $mail->line('**'.$this->label($check).'**: '.$check->detail);
        }

        if ($this->fixed !== []) {
            $mail->line(__('monitoring.alerts.fixed_line', ['checks' => implode(', ', array_map($this->label(...), $this->fixed))]));
        }

        return $mail
            ->action(__('monitoring.alerts.open'), route('filament.admin.pages.system-health'))
            ->line(__('monitoring.alerts.server', ['server' => gethostname() ?: '–', 'time' => now()->format('Y-m-d H:i T')]));
    }

    private function label(HealthCheck $check): string
    {
        return __('monitoring.checks.'.$check->name);
    }
}

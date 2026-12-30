<?php

use App\Filament\Admin\Pages\SystemHealth;
use App\Models\User;
use App\Notifications\SystemHealthNotification;
use App\Support\Monitoring\HealthAlerts;
use App\Support\Monitoring\HealthCheck;
use App\Support\Monitoring\ServerResources;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

beforeEach(function () {
    $this->freezeTime();
    $this->admin = User::factory()->superAdmin()->create(['email' => 'admin@example.com', 'has_email_authentication' => true]);
    User::factory()->create();
    $this->cpu = 10;
    $this->mock(ServerResources::class)->shouldReceive('read')->andReturnUsing(fn (): array => ['cpu_percent' => $this->cpu]);
});

/**
 * Let the scheduler run for some minutes with the CPU this busy.
 */
function minutes(int $minutes, int $cpu): void
{
    test()->cpu = $cpu;

    foreach (range(1, $minutes) as $minute) {
        test()->travel(1)->minutes();
        test()->artisan('app:record-health', ['--scheduled' => true])->assertSuccessful();
    }
}

/**
 * The emails sent, as [problems, fixed].
 *
 * @return list<array{0: list<string>, 1: list<string>}>
 */
function alerts(): array
{
    $names = fn (array $checks): array => array_map(fn (HealthCheck $check): string => $check->name, $checks);

    return Notification::sent(new AnonymousNotifiable, SystemHealthNotification::class)
        ->map(fn (SystemHealthNotification $alert): array => [$names($alert->problems), $names($alert->fixed)])
        ->all();
}

it('emails once when a problem lasts, and once when it is fixed', function () {
    Notification::fake();

    minutes(5, cpu: 95);
    expect(alerts())->toBe([]);

    minutes(10, cpu: 95);
    expect(alerts())->toBe([[['cpu'], []]]);

    minutes(5, cpu: 10);
    expect(alerts())->toHaveCount(1);

    minutes(10, cpu: 10);
    expect(alerts())->toBe([[['cpu'], []], [[], ['cpu']]]);
});

it('stays quiet about spikes and flapping', function () {
    Notification::fake();

    minutes(4, cpu: 95);
    minutes(1, cpu: 10);
    minutes(4, cpu: 95);
    minutes(1, cpu: 85);
    expect(alerts())->toBe([]);

    minutes(6, cpu: 95);
    minutes(3, cpu: 10);
    minutes(3, cpu: 95);
    minutes(3, cpu: 10);
    expect(alerts())->toBe([[['cpu'], []]]);
});

it('reminds every day while a problem lasts', function () {
    Notification::fake();

    minutes(6, cpu: 95);
    $this->travel(23)->hours();
    minutes(1, cpu: 95);
    expect(alerts())->toHaveCount(1);

    $this->travel(1)->hours();
    minutes(1, cpu: 95);
    expect(alerts())->toHaveCount(2);
});

it('writes to every super admin, or to the configured addresses', function () {
    $second = User::factory()->superAdmin()->create();
    expect(app(HealthAlerts::class)->recipients())->toBe(['admin@example.com', $second->email]);

    config(['monitoring.alerts.emails' => ['ops@example.com']]);
    expect(app(HealthAlerts::class)->recipients())->toBe(['ops@example.com']);
});

it('can be turned off', function () {
    Notification::fake();
    config(['monitoring.alerts.enabled' => false]);

    minutes(10, cpu: 95);

    expect(alerts())->toBe([]);
});

it('only alerts from the scheduler', function () {
    Notification::fake();
    $this->cpu = 95;

    $this->artisan('app:record-health');
    $this->travel(10)->minutes();
    $this->artisan('app:record-health');

    expect(alerts())->toBe([]);
});

it('tries again later when the email could not be sent', function () {
    $attempts = 0;
    Mail::shouldReceive('mailer')->andReturnUsing(function () use (&$attempts): never {
        $attempts++;

        throw new RuntimeException('The mail server is down.');
    });

    minutes(15, cpu: 95);
    expect($attempts)->toBe(1);

    minutes(10, cpu: 95);
    expect($attempts)->toBe(2);
});

it('says what is wrong, in the platform language, without the queue', function () {
    $this->admin->update(['locale' => 'bn']);
    minutes(6, cpu: 95);

    $message = app('mailer')->getSymfonyTransport()->messages()->sole()->getOriginalMessage();

    expect($message->getSubject())->toBe('['.config('app.name').'] Problem: CPU')
        ->and($message->getTo()[0]->getAddress())->toBe('admin@example.com')
        ->and($message->getHtmlBody())->toContain('95% in use')->toContain('/admin/system-health')
        ->and(new SystemHealthNotification)->not->toBeInstanceOf(ShouldQueue::class);
});

it('sends a test from the health page, and says when no mail service is set up', function () {
    inAdminPanel($this->admin);
    Notification::fake();

    Livewire::test(SystemHealth::class)
        ->callAction('testAlert')
        ->assertNotified(__('monitoring.alerts.logged'));
    expect(alerts())->toBe([[[], []]]);

    config(['mail.default' => 'smtp']);
    Livewire::test(SystemHealth::class)
        ->callAction('testAlert')
        ->assertNotified(__('monitoring.alerts.sent'));
});

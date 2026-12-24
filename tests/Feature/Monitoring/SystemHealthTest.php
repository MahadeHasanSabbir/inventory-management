<?php

use App\Enums\HealthStatus;
use App\Filament\Admin\Pages\SystemHealth;
use App\Filament\Admin\Widgets\SystemLoadChart;
use App\Filament\Admin\Widgets\SystemOverview;
use App\Jobs\WorkerHeartbeat;
use App\Models\FailedJob;
use App\Models\SystemSample;
use App\Models\User;
use App\Support\Monitoring\ErrorLog;
use App\Support\Monitoring\HealthCheck;
use App\Support\Monitoring\HealthChecks;
use App\Support\Monitoring\Heartbeat;
use App\Support\Monitoring\ServerResources;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Livewire\Livewire;

const GB = 1024 ** 3;

beforeEach(function () {
    $this->mock(ServerResources::class)->shouldReceive('read')->andReturn([
        'cpu_percent' => 42.5, 'memory_used' => 6 * GB, 'memory_total' => 8 * GB, 'disk_used' => 95 * GB, 'disk_total' => 100 * GB,
    ])->byDefault();
    $this->admin = User::factory()->superAdmin()->create(['has_email_authentication' => true]);
});

function healthCheck(string $name): HealthCheck
{
    return collect(app()->make(HealthChecks::class)->run())->firstOrFail(fn (HealthCheck $check): bool => $check->name === $name);
}

function failedJob(string $job = 'App\\Jobs\\DeliverWebhook'): FailedJob
{
    DB::table('failed_jobs')->insert([
        'uuid' => $uuid = (string) Str::uuid(),
        'connection' => 'database',
        'queue' => 'default',
        'payload' => json_encode(['uuid' => $uuid, 'displayName' => $job, 'job' => 'x', 'data' => []]),
        'exception' => "RuntimeException: The shop is down in /app/x.php:1\nStack trace:\n#0 secret",
    ]);

    return FailedJob::query()->where('uuid', $uuid)->sole();
}

it('records a sample and the signs of life', function () {
    expect(Heartbeat::Scheduler->isAlive())->toBeFalse();

    // Run by hand it says nothing about the scheduler.
    $this->artisan('app:record-health')->assertSuccessful();
    expect(Heartbeat::Scheduler->isAlive())->toBeFalse()
        ->and(Heartbeat::Worker->isAlive())->toBeTrue();

    $this->artisan('app:record-health', ['--scheduled' => true])->assertSuccessful();
    expect(Heartbeat::Scheduler->isAlive())->toBeTrue();

    $sample = SystemSample::newest();
    expect($sample->cpu_percent)->toBe(42.5)
        ->and($sample->memoryPercent())->toBe(75.0)
        ->and($sample->diskPercent())->toBe(95.0);
});

it('reads CPU and memory use from Linux', function () {
    $before = ServerResources::cpuTimes("cpu  100 0 100 700 100 0 0 0 0 0\ncpu0 1 1 1 1");
    $after = ServerResources::cpuTimes("cpu  150 0 125 755 120 0 0 0 0 0\ncpu0 1 1 1 1");

    expect($before)->toBe([800, 1000])
        ->and(ServerResources::cpuPercent($before, $after))->toBe(50.0)
        ->and(ServerResources::cpuPercent($before, $before))->toBeNull()
        ->and(ServerResources::memory("MemTotal:       1000 kB\nMemFree:         100 kB\nMemAvailable:    400 kB\n"))->toBe([600 * 1024, 1000 * 1024])
        ->and(ServerResources::memory(''))->toBe([null, null]);
});

it('reports a scheduler and worker that stopped', function () {
    expect(healthCheck('scheduler')->status)->toBe(HealthStatus::Critical)
        ->and(healthCheck('worker')->status)->toBe(HealthStatus::Warning);

    Heartbeat::Scheduler->beat();
    expect(healthCheck('scheduler')->status)->toBe(HealthStatus::Ok)
        ->and(healthCheck('worker')->status)->toBe(HealthStatus::Critical);

    Heartbeat::Worker->beat();
    expect(healthCheck('worker')->status)->toBe(HealthStatus::Ok);

    $this->travel(6)->minutes();
    expect(healthCheck('scheduler')->status)->toBe(HealthStatus::Critical);
});

it('reports a queue that is behind and jobs that failed', function () {
    config(['queue.default' => 'database']);
    expect(healthCheck('queue')->status)->toBe(HealthStatus::Ok)
        ->and(healthCheck('failed_jobs')->status)->toBe(HealthStatus::Ok);

    Queue::push(new WorkerHeartbeat);
    expect(healthCheck('queue')->status)->toBe(HealthStatus::Ok);

    $this->travel(11)->minutes();
    expect(healthCheck('queue')->status)->toBe(HealthStatus::Critical);

    failedJob();
    expect(healthCheck('failed_jobs')->status)->toBe(HealthStatus::Warning);
});

it('points out settings that are wrong in production', function () {
    expect(healthCheck('configuration')->status)->toBe(HealthStatus::Ok);

    app()->detectEnvironment(fn (): string => 'production');
    config(['app.debug' => true, 'app.url' => 'http://example.com', 'mail.default' => 'log']);
    $check = healthCheck('configuration');

    expect($check->status)->toBe(HealthStatus::Critical)
        ->and($check->detail)->toContain('APP_DEBUG')->toContain('APP_URL')->toContain('MAIL_MAILER');
});

it('notices a proxy that is not trusted', function () {
    request()->headers->set('X-Forwarded-For', '45.33.32.156');

    expect(healthCheck('configuration')->detail)->toBe(__('monitoring.problems.proxy'));
});

it('shows the page to platform admins only', function () {
    $this->actingAs(User::factory()->create())->get('/admin/system-health')->assertForbidden();

    $this->artisan('app:record-health');
    $this->actingAs($this->admin)->get('/admin/system-health')
        ->assertOk()
        ->assertSee(__('monitoring.checks.database'))
        ->assertSee(__('monitoring.failed_jobs.none'));
});

it('shows what the server uses and warns when it is nearly full', function () {
    inAdminPanel($this->admin);
    Livewire::test(SystemOverview::class)->assertSee(__('monitoring.stats.unknown'));

    Livewire::test(SystemHealth::class)->callAction('measure')->assertNotified(__('monitoring.measured'));

    Livewire::test(SystemOverview::class)
        ->assertSee('42.5%')
        ->assertSee(__('monitoring.stats.of', ['used' => '6 GB', 'total' => '8 GB']))
        ->assertSee(HealthStatus::Critical->getLabel());
});

it('says so when the server could not be measured', function () {
    inAdminPanel($this->admin);
    $this->mock(ServerResources::class)->shouldReceive('read')->andReturn(['cpu_percent' => null]);

    Livewire::test(SystemHealth::class)->callAction('measure')->assertNotified(__('monitoring.not_measured'));
});

it('measures this machine', function () {
    $usage = (new ServerResources)->read();

    expect($usage['cpu_percent'])->toBeBetween(0, 100)
        ->and($usage['memory_used'])->toBeGreaterThan(0)->toBeLessThan($usage['memory_total'])
        ->and($usage['disk_used'])->toBeGreaterThan(0)->toBeLessThan($usage['disk_total']);
})->skip(! in_array(PHP_OS_FAMILY, ['Linux', 'Windows'], true), 'Only Linux and Windows can be measured.');

it('averages the chart per step and leaves gaps open', function () {
    inAdminPanel($this->admin);
    $this->travelTo('2026-12-24 12:00:30');

    foreach (['12:00:10' => 20, '11:58:05' => 40, '11:58:50' => 60] as $time => $cpu) {
        SystemSample::query()->forceCreate(['cpu_percent' => $cpu, 'memory_used' => 1, 'memory_total' => 2, 'created_at' => "2026-12-24 {$time}"]);
    }

    $data = (fn (): array => $this->getData())->call(tap(new SystemLoadChart, fn (SystemLoadChart $chart) => $chart->filter = '1'));

    expect($data['labels'])->toHaveCount(60)
        ->and(array_slice($data['labels'], -3))->toBe(['11:58', '11:59', '12:00'])
        ->and(array_slice($data['datasets'][0]['data'], -3))->toBe([50.0, null, 20.0])
        ->and(array_slice($data['datasets'][1]['data'], -3))->toBe([50.0, null, 50.0]);

    Livewire::test(SystemLoadChart::class)->assertOk()->set('filter', '168')->assertOk();
});

it('lists failed jobs without their trace, and retries or deletes them', function () {
    inAdminPanel($this->admin);
    config(['queue.default' => 'database']);
    [$first, $second] = [failedJob(), failedJob()];

    $page = Livewire::test(SystemHealth::class)
        ->assertCanSeeTableRecords([$first, $second])
        ->assertSee('DeliverWebhook')
        ->assertSee('The shop is down')
        ->assertDontSee('/app/x.php')
        ->assertDontSee('#0 secret');

    $page->callAction(TestAction::make('retry')->table($first))->assertNotified(__('monitoring.failed_jobs.done.retry'));
    expect(DB::table('jobs')->count())->toBe(1)
        ->and(FailedJob::query()->pluck('uuid')->all())->toBe([$second->uuid]);

    $page->callAction(TestAction::make('forget')->table($second));
    expect(FailedJob::query()->exists())->toBeFalse()
        ->and(DB::table('jobs')->count())->toBe(1);
});

it('shows the newest errors of the log, without their details', function () {
    $file = tempnam(sys_get_temp_dir(), 'log');
    file_put_contents($file, implode("\n", [
        '[2026-12-24 10:00:00] local.ERROR: First {"exception":"[object] secret"}',
        '[stacktrace]',
        '[2026-12-24 10:01:00] local.INFO: Nothing wrong',
        '[2026-12-24 10:02:00] local.CRITICAL: Second',
    ]));
    config(['logging.default' => 'stack', 'logging.channels.stack.channels' => ['stderr', 'single'], 'logging.channels.single.path' => $file]);

    expect(ErrorLog::newest())->toBe([
        ['at' => '2026-12-24 10:02:00', 'level' => 'CRITICAL', 'message' => 'Second'],
        ['at' => '2026-12-24 10:00:00', 'level' => 'ERROR', 'message' => 'First'],
    ])->and(ErrorLog::newest(1))->toHaveCount(1);

    unlink($file);
    expect(ErrorLog::newest())->toBe([]);
});

it('prunes old samples', function () {
    SystemSample::query()->forceCreate(['created_at' => now()->subDays(8)]);
    $new = SystemSample::query()->create([]);

    $this->artisan('model:prune', ['--model' => [SystemSample::class]])->assertSuccessful();

    expect(SystemSample::query()->pluck('id')->all())->toBe([$new->id]);
});

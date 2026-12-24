<?php

namespace App\Support\Monitoring;

use App\Enums\HealthStatus;
use App\Models\FailedJob;
use App\Models\SystemSample;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Number;
use Illuminate\Support\Str;
use Throwable;

/**
 * Whether the parts the app depends on work right now. Every check is quick
 * enough to run while a page loads.
 */
final class HealthChecks
{
    public function __construct(private readonly Request $request) {}

    /**
     * @return list<HealthCheck>
     */
    public function run(): array
    {
        return [
            $this->attempt('database', $this->database(...)),
            $this->attempt('cache', $this->cache(...)),
            $this->attempt('storage', $this->storage(...)),
            $this->attempt('scheduler', $this->scheduler(...)),
            $this->attempt('worker', $this->worker(...)),
            $this->attempt('queue', $this->queue(...)),
            $this->attempt('failed_jobs', $this->failedJobs(...), alertOnWarning: true),
            $this->attempt('configuration', $this->configuration(...)),
        ];
    }

    /**
     * How full the server was at the newest measurement. The health page shows
     * these as figures instead.
     *
     * @return list<HealthCheck>
     */
    public function usage(): array
    {
        $sample = SystemSample::newest();
        $check = fn (string $name, ?float $percent): HealthCheck => new HealthCheck(
            $name,
            HealthStatus::ofUsage($percent),
            $percent === null ? '–' : __('monitoring.details.usage', ['percent' => Number::percentage($percent, maxPrecision: 1)]),
        );

        return [
            $check('cpu', $sample?->cpu_percent),
            $check('memory', $sample?->memoryPercent()),
            $check('disk', $sample?->diskPercent()),
        ];
    }

    /**
     * No mail service is set up: emails are only written down.
     */
    public static function mailGoesNowhere(): bool
    {
        return in_array(config('mail.default'), ['log', 'array'], true);
    }

    /**
     * A check that throws has found a problem.
     *
     * @param  callable(): array{0: HealthStatus, 1: string}  $check
     */
    private function attempt(string $name, callable $check, bool $alertOnWarning = false): HealthCheck
    {
        try {
            [$status, $detail] = $check();

            return new HealthCheck($name, $status, $detail, $alertOnWarning);
        } catch (Throwable $exception) {
            report($exception);

            return new HealthCheck($name, HealthStatus::Critical, Str::limit($exception->getMessage(), 200));
        }
    }

    /**
     * @return array{0: HealthStatus, 1: string}
     */
    private function database(): array
    {
        $start = hrtime(true);
        DB::select('select 1');
        $ms = (hrtime(true) - $start) / 1e6;

        $used = (int) (DB::selectOne("show global status like 'Threads_connected'")->Value ?? 0);
        $allowed = (int) (DB::selectOne("show variables like 'max_connections'")->Value ?? 0);
        $crowded = $allowed > 0 && $used / $allowed * 100 >= config('monitoring.connections_warning');

        return [
            $crowded || $ms >= config('monitoring.database_warning_ms') ? HealthStatus::Warning : HealthStatus::Ok,
            __('monitoring.details.database', ['ms' => Number::format($ms, maxPrecision: 1), 'used' => $used, 'allowed' => $allowed]),
        ];
    }

    /**
     * @return array{0: HealthStatus, 1: string}
     */
    private function cache(): array
    {
        $key = 'monitoring.check.'.Str::random(8);
        Cache::put($key, 'ok', 10);
        $works = Cache::pull($key) === 'ok';

        return $works
            ? [HealthStatus::Ok, (string) config('cache.default')]
            : [HealthStatus::Critical, __('monitoring.details.cache_failed')];
    }

    /**
     * @return array{0: HealthStatus, 1: string}
     */
    private function storage(): array
    {
        $locked = array_filter(
            [storage_path('app'), storage_path('framework'), storage_path('logs')],
            fn (string $path): bool => ! is_writable($path),
        );

        return $locked === []
            ? [HealthStatus::Ok, __('monitoring.details.writable')]
            : [HealthStatus::Critical, __('monitoring.details.not_writable', ['paths' => implode(', ', array_map(basename(...), $locked))])];
    }

    /**
     * @return array{0: HealthStatus, 1: string}
     */
    private function scheduler(): array
    {
        return $this->heartbeat(Heartbeat::Scheduler);
    }

    /**
     * @return array{0: HealthStatus, 1: string}
     */
    private function worker(): array
    {
        // The scheduler sends the worker its sign of life, so without it nothing is known.
        if (! Heartbeat::Scheduler->isAlive() && ! Heartbeat::Worker->isAlive()) {
            return [HealthStatus::Warning, __('monitoring.details.worker_unknown')];
        }

        return $this->heartbeat(Heartbeat::Worker);
    }

    /**
     * @return array{0: HealthStatus, 1: string}
     */
    private function heartbeat(Heartbeat $heartbeat): array
    {
        $last = $heartbeat->last();

        return [
            $heartbeat->isAlive() ? HealthStatus::Ok : HealthStatus::Critical,
            $last === null ? __('monitoring.details.never') : __('monitoring.details.last_seen', ['time' => $last->diffForHumans()]),
        ];
    }

    /**
     * @return array{0: HealthStatus, 1: string}
     */
    private function queue(): array
    {
        $waiting = Queue::pendingSize();
        $oldest = Queue::creationTimeOfOldestPendingJob();

        if ($waiting === 0 || $oldest === null) {
            return [HealthStatus::Ok, trans_choice('monitoring.details.waiting', $waiting)];
        }

        $since = Carbon::createFromTimestamp($oldest);

        return [
            $since->isBefore(now()->subMinutes(config('monitoring.queue_wait_minutes'))) ? HealthStatus::Critical : HealthStatus::Ok,
            trans_choice('monitoring.details.waiting', $waiting).' · '.__('monitoring.details.oldest', ['time' => $since->diffForHumans()]),
        ];
    }

    /**
     * @return array{0: HealthStatus, 1: string}
     */
    private function failedJobs(): array
    {
        $failed = FailedJob::query()->count();

        return [$failed > 0 ? HealthStatus::Warning : HealthStatus::Ok, trans_choice('monitoring.details.failed', $failed)];
    }

    /**
     * Settings that are fine while developing but not in production, and
     * mistakes that are never fine.
     *
     * @return array{0: HealthStatus, 1: string}
     */
    private function configuration(): array
    {
        $production = app()->isProduction();

        $problems = array_keys(array_filter([
            'debug' => $production && config('app.debug'),
            'https' => $production && ! str_starts_with((string) config('app.url'), 'https://'),
            'mail' => $production && self::mailGoesNowhere(),
            'opcache' => $production && ! filter_var(ini_get('opcache.enable'), FILTER_VALIDATE_BOOL),
            // Someone forwards requests to us, but we don't believe them: everyone has the proxy's address.
            'proxy' => $this->request->headers->has('X-Forwarded-For') && ! $this->request->isFromTrustedProxy(),
            'migrations' => $this->hasPendingMigrations(),
        ]));

        if ($problems === []) {
            return [HealthStatus::Ok, __('monitoring.details.environment', ['name' => app()->environment()])];
        }

        return [
            in_array('debug', $problems, true) ? HealthStatus::Critical : HealthStatus::Warning,
            implode(' ', array_map(fn (string $problem): string => __('monitoring.problems.'.$problem), $problems)),
        ];
    }

    private function hasPendingMigrations(): bool
    {
        $migrator = app('migrator');
        $files = $migrator->getMigrationFiles([database_path('migrations'), ...$migrator->paths()]);

        return array_diff(array_keys($files), $migrator->getRepository()->getRan()) !== [];
    }
}

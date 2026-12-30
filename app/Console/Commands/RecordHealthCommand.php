<?php

namespace App\Console\Commands;

use App\Jobs\WorkerHeartbeat;
use App\Models\SystemSample;
use App\Support\Monitoring\HealthAlerts;
use App\Support\Monitoring\Heartbeat;
use App\Support\Monitoring\ServerResources;
use Illuminate\Console\Command;

/**
 * Takes the numbers behind the admin panel's system health page, and emails
 * about problems when the scheduler runs it.
 */
class RecordHealthCommand extends Command
{
    protected $signature = 'app:record-health {--scheduled : Run by the scheduler, which proves it is running}';

    protected $description = 'Record CPU, memory, and disk use for the system health page';

    public function handle(ServerResources $resources, HealthAlerts $alerts): int
    {
        if ($this->option('scheduled')) {
            Heartbeat::Scheduler->beat();
        }

        SystemSample::query()->create($resources->read());
        WorkerHeartbeat::dispatch();

        if ($this->option('scheduled')) {
            $alerts->check();
        }

        return self::SUCCESS;
    }
}

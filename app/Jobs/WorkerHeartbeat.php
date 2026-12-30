<?php

namespace App\Jobs;

use App\Support\Monitoring\Heartbeat;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Proves that a queue worker is running. Unique, so these don't pile up
 * while none is.
 */
final class WorkerHeartbeat implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 3600;

    public function handle(): void
    {
        Heartbeat::Worker->beat();
    }
}

<?php

namespace App\Support\Monitoring;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * Signs of life from the processes that run beside the web server.
 */
enum Heartbeat: string
{
    case Scheduler = 'scheduler';
    case Worker = 'worker';

    public function beat(): void
    {
        Cache::put($this->key(), now()->getTimestamp(), now()->addMonth());
    }

    public function last(): ?Carbon
    {
        $timestamp = Cache::get($this->key());

        return is_numeric($timestamp) ? Carbon::createFromTimestamp((int) $timestamp) : null;
    }

    public function isAlive(): bool
    {
        return $this->last()?->isAfter(now()->subMinutes(config('monitoring.heartbeat_minutes'))) === true;
    }

    private function key(): string
    {
        return 'monitoring.heartbeat.'.$this->value;
    }
}

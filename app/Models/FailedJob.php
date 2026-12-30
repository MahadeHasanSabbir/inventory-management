<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Laravel's failed_jobs table, to list it in the admin panel. Read-only:
 * retry and forget go through the queue commands. Platform data.
 *
 * @property int $id
 * @property string $uuid
 * @property string $queue
 * @property string $payload
 * @property string $exception
 * @property Carbon $failed_at
 */
class FailedJob extends Model
{
    public $timestamps = false;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['failed_at' => 'datetime'];
    }

    public function name(): string
    {
        $payload = json_decode($this->payload, true);

        return class_basename((string) ($payload['displayName'] ?? '?'));
    }

    /**
     * The exception's class and message, without the file and the trace.
     */
    public function error(): string
    {
        $line = Str::before($this->exception, "\n");

        return Str::limit((string) preg_replace('/ in \S+:\d+$/', '', trim($line)), 200);
    }
}

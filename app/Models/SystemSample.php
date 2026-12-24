<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * What the server was using at one moment (app:record-health). Platform data.
 *
 * @property int $id
 * @property float|null $cpu_percent
 * @property int|null $memory_used bytes
 * @property int|null $memory_total bytes
 * @property int|null $disk_used bytes
 * @property int|null $disk_total bytes
 * @property Carbon $created_at
 */
class SystemSample extends Model
{
    use MassPrunable;

    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'cpu_percent' => 'float',
        ];
    }

    public static function newest(): ?self
    {
        return self::query()->latest('id')->first();
    }

    public function memoryPercent(): ?float
    {
        return self::percent($this->memory_used, $this->memory_total);
    }

    public function diskPercent(): ?float
    {
        return self::percent($this->disk_used, $this->disk_total);
    }

    private static function percent(?int $used, ?int $total): ?float
    {
        return $used === null || ! $total ? null : round($used / $total * 100, 1);
    }

    /**
     * @return Builder<static>
     */
    public function prunable(): Builder
    {
        return static::query()->where('created_at', '<', now()->subDays(config('monitoring.retention_days')));
    }
}

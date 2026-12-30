<?php

namespace App\Filament\Admin\Widgets;

use App\Enums\HealthStatus;
use App\Enums\LoginEventType;
use App\Filament\Admin\Resources\BlockedIps\BlockedIpResource;
use App\Filament\Admin\Resources\LoginEvents\LoginEventResource;
use App\Models\BlockedIp;
use App\Models\LoginEvent;
use App\Models\SystemSample;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Number;

/**
 * What the server is using, by the newest sample, the queue, and attacks held off.
 */
class SystemOverview extends StatsOverviewWidget
{
    // Shown on the system health page, not on the dashboard.
    protected static bool $isDiscovered = false;

    protected ?string $pollingInterval = '30s';

    protected int|array|null $columns = ['default' => 1, 'sm' => 2, 'xl' => 3];

    protected function getStats(): array
    {
        $sample = SystemSample::newest();
        $blocked = BlockedIp::whereActive(BlockedIp::query())->count();
        $failed = LoginEvent::query()
            ->whereIn('event', [LoginEventType::Failed, LoginEventType::Lockout])
            ->where('created_at', '>=', now()->subDay())
            ->count();

        return [
            $this->usage('cpu', $sample?->cpu_percent, $sample?->created_at->diffForHumans())
                ->icon(Heroicon::OutlinedCpuChip),
            $this->usage('memory', $sample?->memoryPercent(), $this->amount($sample?->memory_used, $sample?->memory_total))
                ->icon(Heroicon::OutlinedSquare3Stack3d),
            $this->usage('disk', $sample?->diskPercent(), $this->amount($sample?->disk_used, $sample?->disk_total))
                ->icon(Heroicon::OutlinedCircleStack),
            Stat::make(__('monitoring.stats.jobs'), Number::format(Queue::pendingSize()))
                ->description(__('monitoring.stats.jobs_hint'))
                ->icon(Heroicon::OutlinedQueueList),
            Stat::make(__('monitoring.stats.failed_logins'), Number::format($failed))
                ->description(__('monitoring.stats.failed_logins_hint'))
                ->icon(Heroicon::OutlinedShieldExclamation)
                ->url(LoginEventResource::getUrl()),
            Stat::make(__('monitoring.stats.blocked'), Number::format($blocked))
                ->description(__('monitoring.stats.blocked_hint'))
                ->icon(Heroicon::OutlinedNoSymbol)
                ->url(BlockedIpResource::getUrl()),
        ];
    }

    private function usage(string $name, ?float $percent, ?string $detail): Stat
    {
        $label = __('monitoring.checks.'.$name);

        if ($percent === null) {
            return Stat::make($label, '–')->description(__('monitoring.stats.unknown'));
        }

        $status = HealthStatus::ofUsage($percent);
        $stat = Stat::make($label, Number::percentage($percent, maxPrecision: 1));

        return $status === HealthStatus::Ok
            ? $stat->description($detail)
            : $stat->description($status->getLabel().' · '.$detail)->descriptionIcon($status->getIcon())->color($status->getColor());
    }

    private function amount(?int $used, ?int $total): ?string
    {
        return $used === null || $total === null
            ? null
            : __('monitoring.stats.of', ['used' => Number::fileSize($used, maxPrecision: 1), 'total' => Number::fileSize($total, maxPrecision: 1)]);
    }
}

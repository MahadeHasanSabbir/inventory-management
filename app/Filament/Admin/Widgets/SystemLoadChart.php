<?php

namespace App\Filament\Admin\Widgets;

use App\Models\SystemSample;
use Filament\Widgets\ChartWidget;
use Illuminate\Support\Carbon;

/**
 * CPU and memory over time, averaged per step. Times without samples (the
 * scheduler or the server was down) are left open in the lines.
 */
class SystemLoadChart extends ChartWidget
{
    // Shown on the system health page, not on the dashboard.
    protected static bool $isDiscovered = false;

    protected int|string|array $columnSpan = 'full';

    protected ?string $maxHeight = '280px';

    protected ?string $pollingInterval = '60s';

    public ?string $filter = '24';

    /** Hours shown => minutes per point. */
    private const array STEPS = [1 => 1, 24 => 15, 168 => 120];

    public function getHeading(): string
    {
        return __('monitoring.chart.title');
    }

    public function getDescription(): string
    {
        return __('monitoring.chart.description', ['timezone' => config('app.timezone')]);
    }

    protected function getFilters(): ?array
    {
        return [
            '1' => __('monitoring.chart.hour'),
            '24' => __('monitoring.chart.day'),
            '168' => __('monitoring.chart.week'),
        ];
    }

    protected function getType(): string
    {
        return 'line';
    }

    protected function getData(): array
    {
        $hours = array_key_exists((int) $this->filter, self::STEPS) ? (int) $this->filter : 24;
        $step = self::STEPS[$hours] * 60;
        $last = intdiv(now()->getTimestamp(), $step) * $step;
        $times = range($last - $hours * 3600 + $step, $last, $step);

        // Averaged by the database: a week is 10,000 samples. Not UNIX_TIMESTAMP,
        // which would read our UTC times in the database's timezone.
        $averages = SystemSample::query()
            ->where('created_at', '>=', Carbon::createFromTimestamp($times[0]))
            ->selectRaw("TIMESTAMPDIFF(SECOND, '1970-01-01', created_at) DIV ? * ? AS time", [$step, $step])
            ->selectRaw('AVG(cpu_percent) AS cpu, AVG(memory_used / memory_total * 100) AS memory')
            ->groupBy('time')
            ->toBase()
            ->get()
            ->keyBy('time');

        $line = fn (string $name, string $colour): array => [
            'label' => __('monitoring.checks.'.$name),
            'data' => array_map(function (int $time) use ($averages, $name): ?float {
                $average = $averages->get($time)?->{$name};

                return $average === null ? null : round((float) $average, 1);
            }, $times),
            'borderColor' => $colour,
            'backgroundColor' => $colour,
            'borderWidth' => 2,
            'pointRadius' => 0,
            'pointHoverRadius' => 4,
            'spanGaps' => false,
        ];

        return [
            'datasets' => [
                $line('cpu', '#2a78d6'),
                $line('memory', '#eb6834'),
            ],
            'labels' => array_map(
                fn (int $time): string => Carbon::createFromTimestamp($time, config('app.timezone'))->translatedFormat($hours > 24 ? 'j M H:i' : 'H:i'),
                $times,
            ),
        ];
    }

    protected function getOptions(): array
    {
        return [
            'interaction' => ['mode' => 'index', 'intersect' => false],
            'scales' => [
                'x' => ['ticks' => ['maxTicksLimit' => 8, 'maxRotation' => 0, 'autoSkipPadding' => 16], 'grid' => ['display' => false]],
                'y' => ['min' => 0, 'max' => 100, 'ticks' => ['stepSize' => 25]],
            ],
            'plugins' => ['legend' => ['position' => 'bottom']],
        ];
    }
}

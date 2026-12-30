<?php

namespace App\Support\Monitoring;

use Symfony\Component\Process\Process;
use Throwable;

/**
 * CPU, memory and disk of the machine this runs on. Linux (/proc) in
 * production, Windows (CIM) for development; null where it can't be measured.
 * Takes from half a second to a few, so it runs in app:record-health and
 * never in a page.
 */
class ServerResources
{
    /**
     * @return array{cpu_percent: float|null, memory_used: int|null, memory_total: int|null, disk_used: int|null, disk_total: int|null}
     */
    public function read(): array
    {
        try {
            $usage = match (PHP_OS_FAMILY) {
                'Linux' => $this->linux(),
                'Windows' => $this->windows(),
                default => [null, null, null],
            };
        } catch (Throwable $exception) {
            report($exception);
            $usage = [null, null, null];
        }

        [$cpu, $memoryUsed, $memoryTotal] = $usage;
        $diskTotal = @disk_total_space(base_path());
        $diskFree = @disk_free_space(base_path());

        return [
            'cpu_percent' => $cpu,
            'memory_used' => $memoryUsed,
            'memory_total' => $memoryTotal,
            'disk_used' => $diskTotal === false || $diskFree === false ? null : (int) ($diskTotal - $diskFree),
            'disk_total' => $diskTotal === false ? null : (int) $diskTotal,
        ];
    }

    /**
     * @return array{0: float|null, 1: int|null, 2: int|null}
     */
    private function linux(): array
    {
        $before = self::cpuTimes((string) file_get_contents('/proc/stat'));
        usleep(500_000);
        $after = self::cpuTimes((string) file_get_contents('/proc/stat'));

        return [self::cpuPercent($before, $after), ...self::memory((string) file_get_contents('/proc/meminfo'))];
    }

    /**
     * @return array{0: int, 1: int} idle and total ticks since boot, from /proc/stat
     */
    public static function cpuTimes(string $stat): array
    {
        preg_match('/^cpu\s+(.+)$/m', $stat, $line);
        // user nice system idle iowait irq softirq steal (guest time is already part of user).
        $ticks = array_slice(array_map(intval(...), preg_split('/\s+/', trim($line[1] ?? '')) ?: []), 0, 8);

        return [($ticks[3] ?? 0) + ($ticks[4] ?? 0), (int) array_sum($ticks)];
    }

    /**
     * @param  array{0: int, 1: int}  $before
     * @param  array{0: int, 1: int}  $after
     */
    public static function cpuPercent(array $before, array $after): ?float
    {
        $total = $after[1] - $before[1];

        return $total <= 0 ? null : round(max(0, min(100, 100 * (1 - ($after[0] - $before[0]) / $total))), 2);
    }

    /**
     * @return array{0: int|null, 1: int|null} used and total bytes, from /proc/meminfo
     */
    public static function memory(string $meminfo): array
    {
        preg_match('/^MemTotal:\s+(\d+)/m', $meminfo, $total);
        // What programs can still get, which counts the file cache as free.
        preg_match('/^MemAvailable:\s+(\d+)/m', $meminfo, $available);

        return isset($total[1], $available[1])
            ? [((int) $total[1] - (int) $available[1]) * 1024, (int) $total[1] * 1024]
            : [null, null];
    }

    /**
     * @return array{0: float|null, 1: int|null, 2: int|null}
     */
    private function windows(): array
    {
        $script = '$cpu = (Get-CimInstance Win32_Processor | Measure-Object LoadPercentage -Average).Average; '
            .'$os = Get-CimInstance Win32_OperatingSystem; '
            .'[int]$cpu, $os.TotalVisibleMemorySize, $os.FreePhysicalMemory -join [char]32';

        // PowerShell won't start without SystemRoot, which PHP's web server doesn't pass on.
        $process = new Process(['powershell', '-NoProfile', '-NonInteractive', '-Command', $script], env: [
            'SystemRoot' => getenv('SystemRoot') ?: 'C:\\Windows',
        ]);
        $process->setTimeout(20)->mustRun();

        [$cpu, $total, $free] = array_map(intval(...), explode(' ', trim($process->getOutput())));

        return [(float) $cpu, ($total - $free) * 1024, $total * 1024];
    }
}

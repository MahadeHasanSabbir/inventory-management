<?php

namespace App\Support\Monitoring;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Monolog\Handler\StreamHandler;

/**
 * The newest errors in the application's log file. Only their time, level and
 * first line: the rest can hold customer data. Empty when the log goes elsewhere.
 */
final class ErrorLog
{
    /** Read from the end of the file, which can be huge. */
    private const int TAIL_BYTES = 512 * 1024;

    /**
     * @return list<array{at: string, level: string, message: string}> newest first
     */
    public static function newest(int $limit = 10): array
    {
        $path = self::path();

        if ($path === null || ! is_readable($path)) {
            return [];
        }

        $tail = (string) file_get_contents($path, offset: max(0, (int) filesize($path) - self::TAIL_BYTES));
        preg_match_all('/^\[(\d{4}-\d\d-\d\d[^\]]*)\] \w+\.(ERROR|CRITICAL|ALERT|EMERGENCY): (.*)$/m', $tail, $lines, PREG_SET_ORDER);

        return array_map(fn (array $line): array => [
            'at' => $line[1],
            'level' => $line[2],
            // Laravel appends the context (with the stack trace) as JSON.
            'message' => Str::limit(mb_scrub(trim(Str::before($line[3], ' {"'))), 200),
        ], array_slice(array_reverse($lines), 0, $limit));
    }

    /**
     * The first file the default log channel writes to.
     */
    private static function path(): ?string
    {
        foreach (Log::getHandlers() as $handler) {
            if ($handler instanceof StreamHandler && is_file((string) $handler->getUrl())) {
                return $handler->getUrl();
            }
        }

        return null;
    }
}

<?php

namespace App\Jobs;

use App\Jobs\Middleware\WithCompanyContext;
use App\Support\Images\ResponsiveImages;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Makes the smaller copies of an uploaded picture.
 */
class MakeImageSizes implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** Enough for the biggest picture ResponsiveImages takes. */
    private const string MEMORY = '512M';

    public function __construct(public readonly int $companyId, public readonly string $path) {}

    /**
     * @return list<object>
     */
    public function middleware(): array
    {
        return [new WithCompanyContext($this->companyId)];
    }

    public function handle(ResponsiveImages $images): void
    {
        $limit = (string) ini_get('memory_limit');

        // Running out would take the queue worker down, for every company.
        if (ini_parse_quantity($limit) > 0 && ini_parse_quantity($limit) < ini_parse_quantity(self::MEMORY)) {
            ini_set('memory_limit', self::MEMORY);
        }

        try {
            $images->make($this->path);
        } finally {
            ini_set('memory_limit', $limit);
        }
    }
}

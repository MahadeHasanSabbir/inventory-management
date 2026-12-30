<?php

namespace App\Jobs;

use App\Jobs\Middleware\WithCompanyContext;
use App\Services\Forecasting\VariantMetricsRefresher;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Rebuilds one company's demand forecast and reorder suggestions.
 */
class ComputeVariantMetrics implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public function __construct(public readonly int $companyId) {}

    public function uniqueId(): string
    {
        return (string) $this->companyId;
    }

    /**
     * @return list<object>
     */
    public function middleware(): array
    {
        return [new WithCompanyContext($this->companyId)];
    }

    public function handle(VariantMetricsRefresher $refresher): void
    {
        $refresher->refresh();
    }
}

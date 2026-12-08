<?php

namespace App\Console\Commands;

use App\Jobs\ComputeVariantMetrics;
use App\Models\Company;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('inventory:compute-metrics')]
#[Description('Queue the nightly demand forecast and reorder suggestions of every active company')]
class ComputeVariantMetricsCommand extends Command
{
    public function handle(): int
    {
        $queued = 0;

        Company::query()->whereNull('suspended_at')->select('id')->chunkById(200, function ($companies) use (&$queued): void {
            foreach ($companies as $company) {
                ComputeVariantMetrics::dispatch($company->id);
                $queued++;
            }
        });

        $this->info("Queued {$queued} forecast(s).");

        return self::SUCCESS;
    }
}

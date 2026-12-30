<?php

namespace App\Console\Commands;

use App\Jobs\SendInventoryDigest;
use App\Models\Company;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * Runs hourly; queues each company's digest when it is the digest hour in
 * that company's own timezone, so everyone gets it in their morning.
 */
#[Signature('inventory:send-digests {--now : Send to every company, whatever the local time}')]
#[Description('Queue the daily low-stock and expiry email for companies where it is morning')]
class SendInventoryDigestsCommand extends Command
{
    public const int DIGEST_HOUR = 8;

    public function handle(): int
    {
        $queued = 0;

        Company::query()->whereNull('suspended_at')->select(['id', 'timezone'])->chunkById(200, function ($companies) use (&$queued): void {
            foreach ($companies as $company) {
                if ($this->option('now') || Carbon::now($company->timezone)->hour === self::DIGEST_HOUR) {
                    SendInventoryDigest::dispatch($company->id);
                    $queued++;
                }
            }
        });

        $this->info("Queued {$queued} digest(s).");

        return self::SUCCESS;
    }
}

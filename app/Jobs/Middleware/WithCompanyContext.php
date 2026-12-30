<?php

namespace App\Jobs\Middleware;

use App\Models\Company;
use App\Support\Tenancy\CurrentCompany;
use Closure;

/**
 * Queued-job middleware: runs the job as the company it was dispatched for.
 *
 * Usage in a job: `public function middleware(): array { return [new WithCompanyContext($this->companyId)]; }`
 * The previous context is restored afterwards, so a long-running worker never
 * leaks one company's context into the next job.
 */
final class WithCompanyContext
{
    public function __construct(private readonly int $companyId) {}

    public function handle(object $job, Closure $next): mixed
    {
        $company = Company::query()->findOrFail($this->companyId);

        return app(CurrentCompany::class)->runAs($company, fn () => $next($job));
    }
}

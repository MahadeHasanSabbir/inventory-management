<?php

namespace App\Support\Tenancy;

use App\Models\Company;
use Closure;

/**
 * Holds the company the current request, job or command is acting for.
 *
 * Bound as a singleton. Set by the Filament tenant middleware, the API token
 * middleware and the queued-job middleware. Tenant models refuse to query or
 * save while it is empty (see BelongsToCompany).
 */
final class CurrentCompany
{
    private ?Company $company = null;

    public function set(?Company $company): void
    {
        $this->company = $company;

        if (function_exists('setPermissionsTeamId')) {
            setPermissionsTeamId($company?->getKey());
        }
    }

    public function get(): ?Company
    {
        return $this->company;
    }

    public function id(): ?int
    {
        return $this->company?->getKey();
    }

    public function has(): bool
    {
        return $this->company !== null;
    }

    public function require(): Company
    {
        return $this->company ?? throw new MissingCompanyContext;
    }

    /**
     * Run a callback as the given company, restoring the previous context after.
     *
     * @template TReturn
     *
     * @param  Closure(Company): TReturn  $callback
     * @return TReturn
     */
    public function runAs(Company $company, Closure $callback): mixed
    {
        $previous = $this->company;
        $this->set($company);

        try {
            return $callback($company);
        } finally {
            $this->set($previous);
        }
    }

    public function forget(): void
    {
        $this->set(null);
    }
}

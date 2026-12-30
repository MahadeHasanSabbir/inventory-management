<?php

namespace App\Models\Concerns;

use App\Models\Company;
use App\Support\Tenancy\CompanyScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The read side of tenancy: every query is limited to the current company
 * and throws when none is set. Tenant models get it through BelongsToCompany,
 * which adds the write guard; a model filed under some other company than
 * the current one (the activity log) uses it alone.
 *
 * Platform code opts out with Model::withoutCompanyScope().
 *
 * @mixin Model
 */
trait ScopedToCompany
{
    public static function bootScopedToCompany(): void
    {
        static::addGlobalScope(new CompanyScope);
    }

    /**
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * Query across all companies. Platform (super-admin) code only.
     *
     * @return Builder<static>
     */
    public static function withoutCompanyScope(): Builder
    {
        return static::query()->withoutGlobalScope(CompanyScope::class);
    }
}

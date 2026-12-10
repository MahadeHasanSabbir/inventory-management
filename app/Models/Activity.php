<?php

namespace App\Models;

use App\Models\Concerns\ScopedToCompany;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Spatie\Activitylog\Models\Activity as BaseActivity;

/**
 * One entry in a company's audit trail; never edited.
 *
 * Reads are limited to the current company like any tenant model, but an
 * entry is filed under its subject's company (set by RecordsActivity) rather
 * than the current one, so it skips BelongsToCompany's write guard:
 * registering a new company from inside another must file the new company's
 * "created" entry under the new company.
 *
 * @property int $company_id
 */
class Activity extends BaseActivity
{
    use MassPrunable;
    use ScopedToCompany;

    /**
     * Entries past config activitylog.clean_after_days, across all companies
     * (run by model:prune, without a company).
     *
     * @return Builder<static>
     */
    public function prunable(): Builder
    {
        return static::withoutCompanyScope()
            ->where('created_at', '<', now()->subDays(config('activitylog.clean_after_days')));
    }

    /**
     * Old and new values, keyed by attribute, for the changes table.
     *
     * @return array<string, array{old: mixed, new: mixed}>
     */
    public function changeRows(): array
    {
        $changes = $this->attribute_changes?->toArray() ?? [];
        $new = (array) ($changes['attributes'] ?? []);
        $old = (array) ($changes['old'] ?? []);

        $rows = [];

        foreach (array_unique([...array_keys($old), ...array_keys($new)]) as $key) {
            $rows[$key] = ['old' => $old[$key] ?? null, 'new' => $new[$key] ?? null];
        }

        return $rows;
    }
}

<?php

namespace App\Models\Concerns;

use App\Models\Activity;
use App\Support\Tenancy\MissingCompanyContext;
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Adds a model's creates, updates and deletes to its company's audit trail.
 *
 * - Only changed attributes are kept, as stored in the database (minor units,
 *   raw JSON), so money and translations log without their casts.
 * - Hidden attributes (secrets, token hashes) are never logged.
 * - Saves that only touch system-maintained columns (activityIgnoredChanges)
 *   aren't logged, so stock and delivery bookkeeping don't flood the trail.
 * - The entry belongs to the record's company (activityCompanyId), so it is
 *   filed correctly even when written outside a company context.
 *
 * @mixin Model
 */
trait RecordsActivity
{
    use LogsActivity;

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logAll()
            ->logExcept($this->getHidden())
            ->dontLogIfAttributesChangedOnly($this->activityIgnoredChanges())
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }

    /**
     * Columns the system keeps up to date (costs, counters, timestamps). A
     * save that changes only these isn't logged.
     *
     * @return list<string>
     */
    protected function activityIgnoredChanges(): array
    {
        return [];
    }

    /**
     * The company whose audit trail gets this record's entries.
     */
    protected function activityCompanyId(): ?int
    {
        $id = $this->getAttribute('company_id');

        return $id === null ? null : (int) $id;
    }

    public function beforeActivityLogged(Activity $activity, string $event): void
    {
        $activity->company_id = $this->activityCompanyId() ?? throw new MissingCompanyContext(
            'Refusing to log activity for ['.static::class.'] without a company.'
        );
    }

    /**
     * Values as stored, without casts. (The package's useAttributeRawValues
     * option still runs enum casts over the raw value and throws, so the
     * lookup is replaced instead.)
     *
     * @return array<string, mixed>
     */
    protected static function resolveAttributeValue(Model $model, string $attribute, LogOptions $options): array
    {
        return [$attribute => $model->getAttributes()[$attribute] ?? null];
    }

    /**
     * The package re-reads the row after every save to log it; the saved model
     * already holds the values written, so skipping the re-read saves a query
     * per write. (Columns filled only by database defaults are left out of
     * "created" entries.)
     */
    protected function resolveModelForLogging(string $processingEvent): static
    {
        return $this;
    }
}

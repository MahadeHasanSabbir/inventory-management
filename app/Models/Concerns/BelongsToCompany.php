<?php

namespace App\Models\Concerns;

use App\Support\Tenancy\CurrentCompany;
use App\Support\Tenancy\MissingCompanyContext;
use Illuminate\Database\Eloquent\Model;

/**
 * Marks a model as tenant data.
 *
 * - Every query is limited to the current company and throws when none is set
 *   (ScopedToCompany).
 * - New rows get company_id from the current company.
 * - A row can never be saved into a company other than the current one.
 *
 * Platform code opts out with Model::withoutCompanyScope().
 *
 * @mixin Model
 */
trait BelongsToCompany
{
    use ScopedToCompany;

    public static function bootBelongsToCompany(): void
    {
        // "saving" fires before "creating", so the company is filled and checked here for both.
        static::saving(function (Model $model): void {
            $current = app(CurrentCompany::class)->id();

            if ($model->getAttribute('company_id') === null) {
                $model->setAttribute('company_id', $current ?? throw new MissingCompanyContext(
                    'No current company is set; refusing to save ['.$model::class.'].'
                ));

                return;
            }

            if ($current !== null && (int) $model->getAttribute('company_id') !== $current) {
                throw new MissingCompanyContext(
                    'Refusing to save ['.$model::class.'] into a company other than the current one.'
                );
            }
        });
    }
}

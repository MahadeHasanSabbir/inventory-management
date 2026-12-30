<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Str;

/**
 * Fills `slug` from slugSource() when left blank, unique within the company.
 * Slugs are stable: renaming does not change them.
 *
 * @mixin Model
 */
trait HasCompanySlug
{
    abstract protected function slugSource(): string;

    public static function bootHasCompanySlug(): void
    {
        static::saving(function (self $model): void {
            if (blank($model->getAttribute('slug'))) {
                $model->setAttribute('slug', $model->uniqueSlug(Str::slug($model->slugSource())));
            } else {
                $model->setAttribute('slug', Str::slug($model->getAttribute('slug')));
            }
        });
    }

    protected function uniqueSlug(string $base): string
    {
        $base = $base !== '' ? Str::limit($base, 120, '') : Str::lower(Str::random(8));
        $slug = $base;

        // Soft-deleted records still hold theirs.
        while (static::query()->withoutGlobalScope(SoftDeletingScope::class)->where('slug', $slug)->whereKeyNot($this->getKey())->exists()) {
            $slug = $base.'-'.Str::lower(Str::random(4));
        }

        return $slug;
    }
}

<?php

namespace App\Models\Concerns;

use App\Jobs\MakeImageSizes;
use App\Support\Images\ResponsiveImages;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Pictures on the public disk, by path: makes the smaller copies of new ones,
 * and deletes replaced ones and those of deleted records.
 *
 * @mixin Model
 */
trait HasImages
{
    /**
     * Columns holding a path or a JSON list of paths.
     *
     * @return list<string>
     */
    protected static function imageColumns(): array
    {
        return ['image_path'];
    }

    public static function bootHasImages(): void
    {
        static::saved(function (self $model): void {
            $now = self::imagePaths($model->getAttributes());
            $before = self::imagePaths($model->getRawOriginal());

            foreach (array_diff($now, $before) as $path) {
                MakeImageSizes::dispatch((int) $model->getAttribute('company_id'), $path)->afterCommit();
            }

            if (($gone = array_values(array_diff($before, $now))) !== []) {
                app(ResponsiveImages::class)->delete($gone);
            }
        });

        // Soft-deleted records keep their pictures.
        $delete = function (self $model): void {
            if (($paths = self::imagePaths($model->getAttributes())) !== []) {
                app(ResponsiveImages::class)->delete($paths);
            }
        };

        in_array(SoftDeletes::class, class_uses_recursive(static::class), true)
            ? static::registerModelEvent('forceDeleted', $delete)
            : static::deleted($delete);
    }

    /**
     * Records showing the picture.
     *
     * @param  Builder<static>  $query
     */
    public function scopeUsingImage(Builder $query, string $path): void
    {
        $query->where(function (Builder $query) use ($path): void {
            foreach (static::imageColumns() as $column) {
                $this->hasCast($column, 'array')
                    ? $query->orWhereJsonContains($column, $path)
                    : $query->orWhere($column, $path);
            }
        });
    }

    /**
     * @param  array<string, mixed>  $attributes  as stored
     * @return list<string>
     */
    private static function imagePaths(array $attributes): array
    {
        $paths = [];

        foreach (static::imageColumns() as $column) {
            $value = $attributes[$column] ?? null;
            $paths = [...$paths, ...(is_string($value) && str_starts_with($value, '[') ? json_decode($value, true) : [$value])];
        }

        return array_values(array_filter($paths, is_string(...)));
    }
}

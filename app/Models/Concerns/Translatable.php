<?php

namespace App\Models\Concerns;

use App\Support\Localization\Locales;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Spatie\Translatable\HasTranslations;

/**
 * JSON columns holding one value per supported language ({"en": "...", "bn": "..."}).
 *
 * Reading the attribute gives the current language, falling back to English;
 * toArray() and forms get every translation. Blank translations are dropped on save.
 *
 * @mixin Model
 */
trait Translatable
{
    use HasTranslations;

    public static function bootTranslatable(): void
    {
        static::saving(function (self $model): void {
            foreach ($model->getTranslatableAttributes() as $key) {
                if (! $model->isDirty($key)) {
                    continue;
                }

                $translations = array_filter($model->getTranslations($key), filled(...));

                $model->attributes[$key] = $translations === []
                    ? null
                    : json_encode($translations, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            }
        });
    }

    /**
     * Case-insensitive search in any language of a translatable column.
     *
     * @param  Builder<static>  $query
     */
    public function scopeWhereTranslationLike(Builder $query, string $column, string $search): void
    {
        $wrapped = $query->getQuery()->getGrammar()->wrap($query->qualifyColumn($column));
        $needle = '%'.addcslashes(mb_strtolower($search), '%_\\').'%';

        $query->where(function (Builder $query) use ($wrapped, $needle): void {
            foreach (array_keys(Locales::options()) as $locale) {
                $query->orWhereRaw("LOWER(JSON_UNQUOTE(JSON_EXTRACT({$wrapped}, ?))) LIKE ?", ['$."'.$locale.'"', $needle]);
            }
        });
    }
}

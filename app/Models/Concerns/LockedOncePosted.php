<?php

namespace App\Models\Concerns;

use App\Services\Inventory\StockException;
use Illuminate\Database\Eloquent\Model;

/**
 * For document lines: once the document is posted it is history, and its
 * lines can no longer be changed or removed. The using model defines a
 * document() relation to a model with isDraft().
 *
 * @phpstan-require-extends Model
 */
trait LockedOncePosted
{
    public static function bootLockedOncePosted(): void
    {
        $guard = function (Model $line): void {
            $document = $line->getRelationValue('document');

            if ($document !== null && ! $document->isDraft()) {
                throw StockException::because('not_draft');
            }
        };

        static::saving($guard);
        static::deleting($guard);
    }
}

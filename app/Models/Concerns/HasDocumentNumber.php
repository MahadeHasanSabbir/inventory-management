<?php

namespace App\Models\Concerns;

use App\Models\NumberSequence;
use App\Support\Tenancy\ActingUser;
use Illuminate\Database\Eloquent\Model;

/**
 * Numbers a document from the company's sequence (e.g. ADJ-000001) when
 * created, and records who created it.
 *
 * @mixin Model
 */
trait HasDocumentNumber
{
    abstract public static function numberPrefix(): string;

    public static function bootHasDocumentNumber(): void
    {
        static::creating(function (self $document): void {
            $document->setAttribute('number', $document->getAttribute('number') ?? NumberSequence::next(static::class, static::numberPrefix()));
            $document->setAttribute('created_by', $document->getAttribute('created_by') ?? ActingUser::id());
        });
    }
}

<?php

namespace App\Http\Api;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Spatie\QueryBuilder\Includes\IncludeInterface;

/**
 * An ?include= that eager-loads the given relations (or nothing, for
 * includes that only change what resources print, like "translations").
 *
 * @implements IncludeInterface<Model>
 */
final readonly class EagerLoad implements IncludeInterface
{
    /**
     * @param  list<string>  $relations
     */
    public function __construct(private array $relations = []) {}

    public function __invoke(Builder $query, string $include): void
    {
        if ($this->relations !== []) {
            $query->with($this->relations);
        }
    }
}

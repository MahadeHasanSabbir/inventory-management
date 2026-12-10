<?php

namespace App\Enums\Concerns;

/**
 * For string-backed enums.
 */
trait ListsValues
{
    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * The known values among $given (cases or their values, as forms give
     * them), in declaration order, without duplicates.
     *
     * @param  iterable<self|string>  $given
     * @return list<string>
     */
    public static function only(iterable $given): array
    {
        $values = [];

        foreach ($given as $item) {
            $values[] = $item instanceof self ? $item->value : $item;
        }

        return array_values(array_intersect(self::values(), $values));
    }
}

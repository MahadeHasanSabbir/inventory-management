<?php

namespace App\Http\Requests\Api\V1\Concerns;

trait KeepsLineOrder
{
    /**
     * The validated lines in the order they were sent. validated() groups
     * wildcard fields rule by rule, so lines naming a variant_id would
     * otherwise come before lines naming a sku.
     *
     * @param  array<int|string, mixed>  $items
     * @return list<array<string, mixed>>
     */
    protected static function inSentOrder(array $items): array
    {
        ksort($items);

        return array_values($items);
    }
}

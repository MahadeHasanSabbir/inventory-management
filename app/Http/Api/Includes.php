<?php

namespace App\Http\Api;

use Illuminate\Http\Request;

/**
 * The ?include= list (comma separated), for resources deciding what to add.
 */
final class Includes
{
    public static function has(Request $request, string $include): bool
    {
        $includes = $request->query('include');

        return is_string($includes) && in_array($include, array_map(trim(...), explode(',', $includes)), true);
    }
}

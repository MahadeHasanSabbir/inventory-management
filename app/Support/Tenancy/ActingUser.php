<?php

namespace App\Support\Tenancy;

use App\Models\User;

/**
 * The person behind the current request, for "created by" and "done by" columns.
 *
 * API requests authenticate as a Company (its token), not a User, so
 * auth()->id() would be a company id there. This returns null instead.
 */
final class ActingUser
{
    public static function id(): ?int
    {
        $user = auth()->user();

        return $user instanceof User ? $user->id : null;
    }
}

<?php

namespace App\Actions\Sales;

use App\Support\Errors\UserFacingException;

/**
 * A sales rule was broken (sales.errors.*).
 */
final class SalesException extends UserFacingException
{
    protected static function translationGroup(): string
    {
        return 'sales.errors';
    }
}

<?php

namespace App\Actions\Purchasing;

use App\Support\Errors\UserFacingException;

/**
 * A purchasing rule was broken (purchasing.errors.*).
 */
final class PurchasingException extends UserFacingException
{
    protected static function translationGroup(): string
    {
        return 'purchasing.errors';
    }
}

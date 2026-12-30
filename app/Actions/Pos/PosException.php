<?php

namespace App\Actions\Pos;

use App\Support\Errors\UserFacingException;

/**
 * A point-of-sale rule was broken (pos.errors.*).
 */
final class PosException extends UserFacingException
{
    protected static function translationGroup(): string
    {
        return 'pos.errors';
    }
}

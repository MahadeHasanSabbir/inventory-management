<?php

namespace App\Services\Inventory;

use App\Support\Errors\UserFacingException;

/**
 * A stock operation that cannot be done as asked (inventory.errors.*).
 */
final class StockException extends UserFacingException
{
    protected static function translationGroup(): string
    {
        return 'inventory.errors';
    }
}

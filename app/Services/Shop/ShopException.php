<?php

namespace App\Services\Shop;

use App\Support\Errors\UserFacingException;

/**
 * The online shop can't take the order this way (shop.errors.*).
 */
final class ShopException extends UserFacingException
{
    protected static function translationGroup(): string
    {
        return 'shop.errors';
    }
}

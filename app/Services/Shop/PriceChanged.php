<?php

namespace App\Services\Shop;

use App\Support\Errors\UserFacingException;

/**
 * The cart no longer costs what the customer saw. Carries the new quote to show them.
 */
final class PriceChanged extends UserFacingException
{
    public private(set) Quote $quote;

    public static function to(Quote $quote): self
    {
        $changed = self::because('price_changed');
        $changed->quote = $quote;

        return $changed;
    }

    protected static function translationGroup(): string
    {
        return 'shop.errors';
    }
}

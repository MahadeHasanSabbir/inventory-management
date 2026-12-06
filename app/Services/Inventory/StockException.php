<?php

namespace App\Services\Inventory;

use DomainException;

/**
 * A stock operation that cannot be done as asked. The message is translated
 * (inventory.errors.*) and safe to show to the user.
 */
final class StockException extends DomainException
{
    private function __construct(public readonly string $reason, string $message)
    {
        parent::__construct($message);
    }

    /**
     * @param  array<string, string|int>  $replace
     */
    public static function because(string $reason, array $replace = []): self
    {
        return new self($reason, __('inventory.errors.'.$reason, $replace));
    }
}

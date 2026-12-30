<?php

namespace App\Support\Errors;

use DomainException;

/**
 * A business rule was broken. The message is translated (from the
 * subclass's translation group, e.g. inventory.errors.*) and safe to show
 * to the user; the panel shows it instead of failing the request.
 */
abstract class UserFacingException extends DomainException
{
    final protected function __construct(public readonly string $reason, string $message)
    {
        parent::__construct($message);
    }

    /**
     * Translation group holding the messages, e.g. "inventory.errors".
     */
    abstract protected static function translationGroup(): string;

    /**
     * @param  array<string, string|int>  $replace
     */
    public static function because(string $reason, array $replace = []): static
    {
        return new static($reason, __(static::translationGroup().'.'.$reason, $replace));
    }
}

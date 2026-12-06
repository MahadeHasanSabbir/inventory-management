<?php

namespace App\Support\Tenancy;

use LogicException;

/**
 * Thrown when tenant data is touched without a current company.
 *
 * This is deliberate: a missing context must never fall back to "all companies".
 * Platform code that really needs cross-company access opts out explicitly with
 * Model::withoutCompanyScope().
 */
final class MissingCompanyContext extends LogicException
{
    public function __construct(string $message = 'No current company is set; tenant data cannot be accessed.')
    {
        parent::__construct($message);
    }
}

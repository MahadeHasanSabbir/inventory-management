<?php

namespace App\Billing;

use App\Support\Errors\UserFacingException;

/**
 * A plan limit or billing rule was broken (billing.errors.*).
 */
final class BillingException extends UserFacingException
{
    protected static function translationGroup(): string
    {
        return 'billing.errors';
    }
}

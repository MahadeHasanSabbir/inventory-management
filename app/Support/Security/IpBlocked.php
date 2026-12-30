<?php

namespace App\Support\Security;

use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * The request came from a blocked address (see IpBlocklist).
 */
final class IpBlocked extends HttpException
{
    public function __construct()
    {
        parent::__construct(403, __('security.blocked_ips.refused'));
    }
}

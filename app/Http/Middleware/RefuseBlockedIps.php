<?php

namespace App\Http\Middleware;

use App\Enums\IpBlockReason;
use App\Support\Security\IpBlocklist;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * On every request: refuses addresses an admin blocked, and counts requests
 * for paths only vulnerability scanners ask for. Automatic blocks need to
 * know who is asking: see RefuseBlockedGuests and LimitFailedApiTokens.
 */
class RefuseBlockedIps
{
    public function handle(Request $request, Closure $next): Response
    {
        IpBlocklist::refuse($request->ip(), guest: false);

        if ($request->is(config('security.ip_block.probe_paths'))) {
            IpBlocklist::strike(IpBlockReason::Probe, $request->ip());

            throw new NotFoundHttpException;
        }

        return $next($request);
    }
}

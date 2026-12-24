<?php

namespace App\Http\Middleware;

use App\Support\Security\IpBlocklist;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * On web pages, after the session starts: refuses blocked addresses, except
 * to people already signed in (an attacker may share their address).
 */
class RefuseBlockedGuests
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user() === null) {
            IpBlocklist::refuse($request->ip(), guest: true);
        }

        return $next($request);
    }
}

<?php

namespace App\Listeners;

use App\Enums\IpBlockReason;
use App\Events\LoginLockedOut;
use App\Support\Security\IpBlocklist;
use Illuminate\Auth\Events\Failed;
use Illuminate\Http\Request;

/**
 * Failed and refused sign-ins count towards blocking the address they come from.
 */
class CountFailedSignIns
{
    public function __construct(private readonly Request $request) {}

    public function handle(Failed|LoginLockedOut $event): void
    {
        IpBlocklist::strike(IpBlockReason::Login, $this->request->ip());
    }
}

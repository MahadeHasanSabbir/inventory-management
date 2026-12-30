<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum IpBlockReason: string implements HasColor, HasLabel
{
    /** Blocked by a platform admin. */
    case Manual = 'manual';
    /** Too many failed sign-ins. */
    case Login = 'login';
    /** Too many invalid API tokens. */
    case Api = 'api';
    /** Asked for paths only vulnerability scanners ask for. */
    case Probe = 'probe';

    public function getLabel(): string
    {
        return __('security.blocked_ips.reasons.'.$this->value);
    }

    public function getColor(): string
    {
        return $this === self::Manual ? 'danger' : 'warning';
    }
}

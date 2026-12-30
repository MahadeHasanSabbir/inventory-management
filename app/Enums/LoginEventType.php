<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum LoginEventType: string implements HasColor, HasLabel
{
    case Login = 'login';
    case Failed = 'failed';
    case Logout = 'logout';
    case Lockout = 'lockout';

    public function getLabel(): string
    {
        return __('security.login_events.types.'.$this->value);
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Login => 'success',
            self::Failed => 'danger',
            self::Logout => 'gray',
            self::Lockout => 'warning',
        };
    }
}

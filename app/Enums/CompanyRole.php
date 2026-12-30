<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Roles a user can hold inside a company. Stored as spatie role names,
 * assigned per company through permission teams (team key = company_id).
 */
enum CompanyRole: string implements HasLabel
{
    case Owner = 'owner';
    case Admin = 'admin';
    case Manager = 'manager';
    case Cashier = 'cashier';
    case Staff = 'staff';
    case Viewer = 'viewer';

    public function getLabel(): string
    {
        return __('roles.'.$this->value);
    }

    /**
     * Roles whose holders must use MFA when the company requires it.
     */
    public function isPrivileged(): bool
    {
        return in_array($this, [self::Owner, self::Admin], true);
    }

    /**
     * Roles that can be given through an invitation (ownership is never invited).
     *
     * @return list<self>
     */
    public static function invitable(): array
    {
        return array_values(array_filter(self::cases(), fn (self $role) => $role !== self::Owner));
    }
}

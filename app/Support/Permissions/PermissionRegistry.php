<?php

namespace App\Support\Permissions;

use App\Enums\CompanyRole;

/**
 * Single source of truth for permissions and what each role gets.
 *
 * Permission names are "resource.action". Each later phase adds its resources
 * here; `php artisan app:sync-permissions` (also run by the seeder) writes them
 * to the database. Roles are global (company_id = null) and assigned per company.
 */
final class PermissionRegistry
{
    /**
     * @return array<string, list<string>> resource => actions
     */
    public static function resources(): array
    {
        return [
            'company' => ['update', 'delete'],
            'members' => ['view', 'invite', 'manage'],
        ];
    }

    /**
     * @return list<string>
     */
    public static function all(): array
    {
        $permissions = [];

        foreach (self::resources() as $resource => $actions) {
            foreach ($actions as $action) {
                $permissions[] = "{$resource}.{$action}";
            }
        }

        return $permissions;
    }

    /**
     * @return list<string>
     */
    public static function forRole(CompanyRole $role): array
    {
        return match ($role) {
            CompanyRole::Owner => self::all(),
            CompanyRole::Admin => self::except(['company.delete']),
            CompanyRole::Manager => ['members.view'],
            CompanyRole::Cashier, CompanyRole::Staff, CompanyRole::Viewer => [],
        };
    }

    /**
     * @param  list<string>  $excluded
     * @return list<string>
     */
    private static function except(array $excluded): array
    {
        return array_values(array_diff(self::all(), $excluded));
    }
}

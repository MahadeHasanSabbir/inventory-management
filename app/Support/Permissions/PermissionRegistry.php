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
            'exchange_rates' => ['view', 'manage'],
            // Categories, brands, units and tax rates.
            'catalog' => ['manage'],
            'products' => ['view', 'create', 'update', 'delete'],
            'warehouses' => ['manage'],
            // view: stock, ledger, batches, serials, documents
            // adjust: draft adjustments · transfer: create, dispatch, receive
            // count: start counts and enter quantities · post: post adjustments and counts, get stock alerts
            'inventory' => ['view', 'adjust', 'transfer', 'count', 'post'],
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
            CompanyRole::Manager => [
                'members.view',
                'exchange_rates.view', 'exchange_rates.manage',
                'catalog.manage',
                ...self::actionsOf('products'),
                'warehouses.manage',
                ...self::actionsOf('inventory'),
            ],
            // Staff prepare stock work; a manager posts adjustments and counts.
            CompanyRole::Staff => ['products.view', 'inventory.view', 'inventory.adjust', 'inventory.transfer', 'inventory.count'],
            CompanyRole::Cashier => ['products.view', 'inventory.view'],
            CompanyRole::Viewer => ['products.view', 'exchange_rates.view', 'inventory.view'],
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

    /**
     * @return list<string>
     */
    private static function actionsOf(string $resource): array
    {
        return array_map(fn (string $action): string => "{$resource}.{$action}", self::resources()[$resource]);
    }
}

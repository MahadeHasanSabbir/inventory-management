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
            'suppliers' => ['view', 'manage'],
            // view: orders and receipts · create: draft orders · order: place, cancel and close orders
            // receive: record goods arriving against placed orders
            'purchasing' => ['view', 'create', 'order', 'receive'],
            'customers' => ['view', 'manage'],
            // view: orders, invoices, payments and returns · create: draft orders · confirm: confirm and cancel orders
            // fulfil: ship confirmed orders · payments: take payments and give refunds · returns: take goods back
            'sales' => ['view', 'create', 'confirm', 'fulfil', 'payments', 'returns'],
            // sell: open a till session, ring up sales and close one's own session
            // discount: more off a line than CompletePosSale::MAX_DISCOUNT
            // view: sessions and their takings · manage: registers, and closing anyone's session
            'pos' => ['sell', 'discount', 'view', 'manage'],
            // view: sales, profit and stock value reports and exports, and the dashboard's money figures
            'reports' => ['view'],
            // view: banners, pages, delivery areas and coupons of the online shop
            // manage: change them, and the shop's settings (needs the plan's API feature)
            // payments: the SSLCommerz store the customers' money goes to, and the shop's address
            'shop' => ['view', 'manage', 'payments'],
            // manage: choose a plan, pay, cancel (kept while the company is read-only for an unpaid bill)
            'billing' => ['manage'],
            // manage: create and revoke the company's API tokens (needs the plan's API feature)
            'api' => ['manage'],
            // manage: webhook endpoints and their deliveries (needs the plan's webhooks feature)
            'webhooks' => ['manage'],
            // view: the audit trail of who changed what
            'activity' => ['view'],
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
                ...self::actionsOf('suppliers'),
                ...self::actionsOf('purchasing'),
                ...self::actionsOf('customers'),
                ...self::actionsOf('sales'),
                ...self::actionsOf('pos'),
                'shop.view', 'shop.manage',
                'reports.view',
            ],
            // Staff prepare stock work and draft orders, receive goods and ship orders; a manager
            // posts adjustments and counts, places and confirms orders, and handles money and returns.
            CompanyRole::Staff => [
                'products.view', 'inventory.view', 'inventory.adjust', 'inventory.transfer', 'inventory.count',
                'suppliers.view', 'purchasing.view', 'purchasing.create', 'purchasing.receive',
                'customers.view', 'sales.view', 'sales.create', 'sales.fulfil',
                'pos.sell',
            ],
            // The till only (plus looking up items and stock).
            CompanyRole::Cashier => ['products.view', 'inventory.view', 'pos.sell'],
            CompanyRole::Viewer => [
                'products.view', 'exchange_rates.view', 'inventory.view', 'suppliers.view', 'purchasing.view',
                'customers.view', 'sales.view', 'pos.view', 'shop.view',
            ],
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

<?php

namespace App\Billing;

use App\Models\Company;
use App\Models\CompanyInvitation;
use App\Models\PosRegister;
use App\Models\Product;
use App\Models\SalesOrder;
use App\Models\Warehouse;
use App\Support\Tenancy\CurrentCompany;

/**
 * What a company's plan and billing state allow.
 *
 * Plan features and read-only mode are applied to the permissions a role
 * grants (see filterPermissions(), used by User::permissionsIn()), so every
 * policy, page and action that checks a permission follows them. Limits
 * are checked where records are added.
 */
final class PlanLimits
{
    /**
     * Permission resources that need a plan feature.
     */
    private const array FEATURE_PERMISSIONS = [
        'pos' => 'pos',
        'exchange_rates' => 'multi_currency',
        'api' => 'api',
        'webhooks' => 'webhooks',
        'shop' => 'api',
    ];

    /**
     * Permissions a locked (read-only) company keeps besides viewing: paying.
     */
    private const array LOCKED_PERMISSIONS = ['billing.manage'];

    public static function plan(Company $company): Plan
    {
        return $company->billing()->currentPlan();
    }

    public static function hasFeature(Company $company, string $feature): bool
    {
        return self::plan($company)->hasFeature($feature);
    }

    /**
     * Whether the plan includes the online shop.
     */
    public static function hasShop(Company $company): bool
    {
        return self::hasFeature($company, self::FEATURE_PERMISSIONS['shop']);
    }

    /**
     * @throws BillingException when the plan lacks the feature
     */
    public static function ensureFeature(Company $company, string $feature): void
    {
        if (! self::hasFeature($company, $feature)) {
            throw BillingException::because('feature_missing', [
                'feature' => __('billing.features.'.$feature),
                'plan' => self::plan($company)->label(),
            ]);
        }
    }

    /**
     * How much of a limit the company uses now.
     */
    public static function usage(Company $company, string $limit): int
    {
        return app(CurrentCompany::class)->runAs($company, fn (): int => match ($limit) {
            // Members plus invitations still waiting.
            'users' => $company->users()->count() + CompanyInvitation::query()
                ->whereNull('accepted_at')
                ->where('expires_at', '>', now())
                ->count(),
            'products' => Product::query()->count(),
            'warehouses' => Warehouse::query()->where('is_active', true)->count(),
            'pos_registers' => PosRegister::query()->where('is_active', true)->count(),
            'monthly_orders' => SalesOrder::query()
                ->where('created_at', '>=', $company->today()->startOfMonth()->utc())
                ->count(),
            default => 0,
        });
    }

    public static function canAdd(Company $company, string $limit): bool
    {
        $max = self::plan($company)->limit($limit);

        return $max === null || self::usage($company, $limit) < $max;
    }

    /**
     * @throws BillingException when the limit is reached
     */
    public static function ensureCanAdd(Company $company, string $limit): void
    {
        if (! self::canAdd($company, $limit)) {
            $plan = self::plan($company);

            throw BillingException::because('limit_reached', [
                'limit' => __('billing.limits.'.$limit),
                'max' => (int) $plan->limit($limit),
                'plan' => $plan->label(),
            ]);
        }
    }

    /**
     * The permissions a role grants, less what the plan or billing state
     * withholds: features the plan lacks, and everything but viewing and
     * paying while the company is read-only.
     *
     * @param  list<string>  $permissions
     * @return list<string>
     */
    public static function filterPermissions(Company $company, array $permissions): array
    {
        $subscription = $company->billing();
        $plan = $subscription->currentPlan();
        $locked = $subscription->isLocked();

        return array_values(array_filter($permissions, function (string $permission) use ($plan, $locked): bool {
            $feature = self::FEATURE_PERMISSIONS[strstr($permission, '.', true) ?: $permission] ?? null;

            if ($feature !== null && ! $plan->hasFeature($feature)) {
                return false;
            }

            return ! $locked || str_ends_with($permission, '.view') || in_array($permission, self::LOCKED_PERMISSIONS, true);
        }));
    }
}

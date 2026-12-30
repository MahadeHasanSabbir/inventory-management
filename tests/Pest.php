<?php

use App\Billing\Models\Subscription;
use App\Enums\BillingInterval;
use App\Enums\CompanyRole;
use App\Enums\StockMovementType;
use App\Enums\SubscriptionStatus;
use App\Enums\TrackingMode;
use App\Models\Batch;
use App\Models\Company;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StockLevel;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Inventory\StockService;
use App\Support\Permissions\SyncPermissions;
use App\Support\Tenancy\CurrentCompany;
use Filament\Facades\Filament;
use Filament\Support\Facades\FilamentTimezone;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

require_once __DIR__.'/Feature/Shop/helpers.php';

/*
| Feature tests run against the MySQL test database (see phpunit.xml),
| inside a transaction per test, with roles and permissions synced.
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->beforeEach(fn () => app(SyncPermissions::class)())
    ->in('Feature');

/*
| Helpers
*/

/**
 * A company with a member holding the given role. Returns [company, user].
 *
 * @return array{0: Company, 1: User}
 */
function companyWithMember(CompanyRole $role = CompanyRole::Owner, array $companyAttributes = []): array
{
    $user = User::factory()->create();
    $company = Company::factory()->create($companyAttributes);
    $company->addMember($user, $role);

    return [$company, $user];
}

/**
 * Add a member with the given role to an existing company.
 */
function memberWith(Company $company, CompanyRole $role): User
{
    $user = User::factory()->create();
    $company->addMember($user, $role);

    return $user;
}

/**
 * A stocked variant of a new product (in the current company).
 *
 * @param  array<string, mixed>  $variant
 */
function stockItem(TrackingMode $mode = TrackingMode::None, array $variant = [], bool $decimal = false): ProductVariant
{
    $unit = Unit::factory()->create(['allows_decimal' => $decimal]);

    return ProductVariant::factory()
        ->for(Product::factory()->tracking($mode)->state(['unit_id' => $unit->id]))
        ->create(['cost' => '100', ...$variant]);
}

/**
 * Put stock into a warehouse, as bought at the given unit cost.
 *
 * @param  list<string>  $serials
 */
function receiveStock(ProductVariant $variant, Warehouse $warehouse, string $quantity, ?Batch $batch = null, array $serials = [], string $cost = '60'): void
{
    app(StockService::class)->receive($variant, $warehouse, $quantity, StockMovementType::Purchase, unitCost: $cost, batch: $batch, serials: $serials);
}

/**
 * On-hand of one stock level row ("0.000" when there is none).
 */
function levelOf(ProductVariant $variant, Warehouse $warehouse, ?Batch $batch = null): string
{
    return (string) (StockLevel::query()->at($variant->id, $warehouse->id, $batch?->id)->value('on_hand') ?? '0.000');
}

/**
 * Put a company on a paid plan until $until (default: a month from now).
 *
 * @param  array<string, mixed>  $attributes  more subscription attributes (gateway ids, next plan...)
 */
function onPlan(Company $company, string $plan, ?string $until = '+1 month', SubscriptionStatus $status = SubscriptionStatus::Active, array $attributes = []): Subscription
{
    $subscription = $company->billing();
    $subscription->forceFill([
        'plan' => $plan,
        'interval' => BillingInterval::Month,
        'status' => $status,
        'trial_ends_at' => null,
        'current_period_start' => now(),
        'current_period_end' => $until === null ? null : now()->modify($until),
        ...$attributes,
    ])->save();

    return $subscription;
}

/**
 * Make the company current for Eloquent scopes and permissions.
 */
function useCompany(?Company $company): void
{
    app(CurrentCompany::class)->set($company);
}

/**
 * Prepare Filament for Livewire tests of tenant panel pages.
 */
function inAppPanel(Company $company): void
{
    Filament::setCurrentPanel('app');
    Filament::setTenant($company);
    Filament::bootCurrentPanel();
    FilamentTimezone::set($company->timezone);
    useCompany($company);
}

/**
 * Sign in as a platform admin and prepare Filament for Livewire tests of
 * admin panel pages.
 */
function inAdminPanel(?User $admin = null): User
{
    $admin ??= User::factory()->superAdmin()->create(['has_email_authentication' => true]);
    test()->actingAs($admin);
    Filament::setCurrentPanel('admin');
    Filament::bootCurrentPanel();

    return $admin;
}

/**
 * Run a callback as another company (both our scope and Filament's tenant),
 * then switch back. For seeding "foreign" data inside panel tests: once the
 * panel is booted, Filament assigns its own tenant to new resource models.
 *
 * @template TReturn
 *
 * @param  Closure(): TReturn  $callback
 * @return TReturn
 */
function asCompany(Company $company, Closure $callback): mixed
{
    $previousCompany = app(CurrentCompany::class)->get();
    $previousTenant = Filament::getTenant();

    useCompany($company);
    Filament::setTenant($company, isQuiet: true);

    try {
        return $callback();
    } finally {
        useCompany($previousCompany);
        Filament::setTenant($previousTenant, isQuiet: true);
    }
}

/**
 * A plain-text API token for the company (all abilities unless given).
 *
 * @param  list<string>  $abilities
 */
function apiToken(Company $company, array $abilities = ['*'], ?DateTimeInterface $expiresAt = null): string
{
    return $company->createToken('Test shop', $abilities, $expiresAt)->plainTextToken;
}

/**
 * The test case, sending only the given API token on its next request. Headers
 * and guards are reset first: both outlive a request within a test (Sanctum
 * remembers the authenticated company).
 */
function api(string $token): TestCase
{
    app('auth')->forgetGuards();

    return test()->flushHeaders()->withToken($token);
}

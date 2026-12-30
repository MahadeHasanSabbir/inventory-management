<?php

use App\Actions\Team\InviteMember;
use App\Billing\BillingException;
use App\Billing\PlanLimits;
use App\Enums\CompanyRole;
use App\Enums\SubscriptionStatus;
use App\Enums\TrackingMode;
use App\Models\Company;
use App\Models\PosRegister;
use App\Models\Product;
use App\Models\SalesOrder;
use App\Models\User;
use App\Models\Warehouse;

/**
 * The user's permissions as checked fresh (they are memoised per request).
 *
 * @return list<string>
 */
function freshPermissions(User $user, Company $company): array
{
    return User::query()->findOrFail($user->id)->permissionsIn(Company::query()->findOrFail($company->id));
}

beforeEach(function () {
    [$this->company, $this->owner] = companyWithMember(CompanyRole::Owner, ['base_currency' => 'BDT', 'country' => 'BD']);
    useCompany($this->company);
    $this->actingAs($this->owner);
});

it('starts every new company on a free trial of the top plan', function () {
    $subscription = $this->company->billing();

    expect($subscription->status)->toBe(SubscriptionStatus::Trialing)
        ->and($subscription->plan)->toBe('business')
        ->and($subscription->gateway)->toBe(Company::GATEWAY_SSLCOMMERZ)
        ->and($subscription->currency())->toBe('BDT')
        ->and($subscription->trial_ends_at->toDateString())->toBe(now()->addDays(14)->toDateString())
        ->and($subscription->onTrial())->toBeTrue()
        ->and($subscription->isLocked())->toBeFalse()
        ->and(Company::factory()->create()->billing()->currency())->toBe('USD');
});

it('applies the plan’s limits where records are added', function () {
    onPlan($this->company, 'starter');
    Warehouse::factory()->create();

    // One warehouse on Starter: the button goes, and so does the right to add another.
    expect($this->owner->can('create', Warehouse::class))->toBeFalse()
        ->and($this->owner->can('create', Product::class))->toBeTrue()
        ->and(PlanLimits::usage($this->company, 'warehouses'))->toBe(1);

    // A deactivated warehouse frees its place.
    Warehouse::query()->update(['is_active' => false]);
    expect($this->owner->can('create', Warehouse::class))->toBeTrue();

    PosRegister::factory()->create();
    expect($this->owner->can('create', PosRegister::class))->toBeFalse();
});

it('caps sales orders a month however they are made', function () {
    config(['plans.plans.starter.limits.monthly_orders' => 2]);
    onPlan($this->company, 'starter');
    $warehouse = Warehouse::factory()->create();
    $order = fn () => SalesOrder::query()->create(['warehouse_id' => $warehouse->id, 'currency' => 'BDT', 'ordered_on' => today()->toDateString()]);

    $order();
    $order();

    expect(fn () => $order())->toThrow(BillingException::class, 'Your Starter plan allows 2 Sales orders a month')
        ->and($this->owner->can('create', SalesOrder::class))->toBeFalse();

    // A new month, a new allowance.
    $this->travelTo(now()->addMonthNoOverflow()->startOfMonth()->addDay());
    $order();
    expect(SalesOrder::query()->count())->toBe(3);
});

it('counts members and pending invitations as seats', function () {
    onPlan($this->company, 'starter');
    memberWith($this->company, CompanyRole::Staff);
    app(InviteMember::class)($this->company, $this->owner, 'third@example.com', CompanyRole::Staff);

    // Re-sending a pending invitation takes no new seat.
    app(InviteMember::class)($this->company, $this->owner, 'third@example.com', CompanyRole::Staff);

    expect(PlanLimits::usage($this->company, 'users'))->toBe(3)
        ->and(fn () => app(InviteMember::class)($this->company, $this->owner, 'fourth@example.com', CompanyRole::Staff))
        ->toThrow(BillingException::class);
});

it('keeps features to the plans that include them', function () {
    onPlan($this->company, 'starter');

    $permissions = freshPermissions($this->owner, $this->company);
    expect($permissions)->toContain('pos.sell')
        ->not->toContain('exchange_rates.manage')
        ->and(PlanLimits::hasFeature($this->company, 'forecasting'))->toBeFalse();

    // Lots and serials need Growth or better.
    expect(fn () => Product::factory()->tracking(TrackingMode::Batch)->create())->toThrow(BillingException::class);

    onPlan($this->company, 'growth');
    expect(freshPermissions($this->owner, $this->company))->toContain('exchange_rates.manage')
        ->and(Product::factory()->tracking(TrackingMode::Batch)->create()->tracking_mode)->toBe(TrackingMode::Batch);
});

it('makes a company read-only once its trial or its paid period and grace are over', function () {
    $subscription = $this->company->billing();
    $editing = fn (): bool => in_array('products.create', freshPermissions($this->owner, $this->company), true);

    expect($editing())->toBeTrue();

    // The trial ran out: read-only straight away, but viewing and paying stay.
    $subscription->forceFill(['trial_ends_at' => now()->subMinute()])->save();
    $permissions = freshPermissions($this->owner, $this->company);
    expect($subscription->fresh()->isLocked())->toBeTrue()
        ->and($permissions)->not->toContain('products.create')
        ->toContain('products.view')
        ->toContain('reports.view')
        ->toContain('billing.manage');

    // A paid period that ended yesterday: a week's grace first.
    onPlan($this->company, 'growth', '-1 day', SubscriptionStatus::PastDue);
    expect($this->company->fresh()->billing()->inGrace())->toBeTrue()
        ->and($editing())->toBeTrue();

    onPlan($this->company, 'growth', '-8 days', SubscriptionStatus::PastDue);
    expect($this->company->fresh()->billing()->isLocked())->toBeTrue()
        ->and($editing())->toBeFalse();

    // A cancelled plan gets no grace.
    onPlan($this->company, 'growth', '-1 day', SubscriptionStatus::Cancelled);
    expect($this->company->fresh()->billing()->isLocked())->toBeTrue();
});

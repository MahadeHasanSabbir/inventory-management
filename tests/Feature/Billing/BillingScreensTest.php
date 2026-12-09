<?php

use App\Billing\Models\BillingInvoice;
use App\Billing\Stripe\StripeApi;
use App\Enums\BillingInvoiceStatus;
use App\Enums\CompanyRole;
use App\Enums\SubscriptionStatus;
use App\Filament\Admin\Resources\BillingInvoices\Pages\ListBillingInvoices;
use App\Filament\Admin\Resources\Subscriptions\Pages\EditSubscription;
use App\Filament\Admin\Resources\Subscriptions\Pages\ListSubscriptions;
use App\Filament\App\Pages\ManageBilling;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Livewire\Livewire;

beforeEach(function () {
    [$this->company, $this->owner] = companyWithMember(CompanyRole::Owner);
    $this->actingAs($this->owner);
    inAppPanel($this->company);
});

it('shows the plan, usage and plans to owners only', function () {
    $this->get(ManageBilling::getUrl())
        ->assertOk()
        ->assertSee(__('billing.state.trial', ['date' => $this->company->billing()->trial_ends_at->toFormattedDateString()]))
        ->assertSee('Starter')
        ->assertSee('Growth')
        ->assertSee(__('billing.limits.monthly_orders'));

    $this->actingAs(memberWith($this->company, CompanyRole::Manager))
        ->get(ManageBilling::getUrl())
        ->assertForbidden();
});

it('sends the owner to checkout for a chosen plan', function () {
    $stripe = Mockery::mock(StripeApi::class);
    $stripe->shouldReceive('createCheckoutSession')->once()->andReturn(['url' => 'https://checkout.stripe.test/x']);
    app()->instance(StripeApi::class, $stripe);

    Livewire::test(ManageBilling::class)
        ->callAction(TestAction::make('choosePlan')->arguments(['plan' => 'growth', 'interval' => 'year']))
        ->assertRedirect('https://checkout.stripe.test/x');
});

it('warns before the trial ends and once the company is read-only', function () {
    $this->travelTo(now()->addDays(10));
    $this->get(ManageBilling::getUrl())->assertSee('Your free trial ends in 4 days.');

    $this->travelTo(now()->addDays(10));
    $this->get("/app/{$this->company->slug}")
        ->assertOk()
        ->assertSee(__('billing.banner.locked'));

    // Still able to look, not to change.
    expect(User::query()->find($this->owner->id)->hasCompanyPermission($this->company->fresh(), 'products.view'))->toBeTrue()
        ->and(User::query()->find($this->owner->id)->hasCompanyPermission($this->company->fresh(), 'products.create'))->toBeFalse();
    $this->get(ManageBilling::getUrl())->assertOk();
});

it('reports how the payment went on return', function () {
    Livewire::withQueryParams(['payment' => 'success'])
        ->test(ManageBilling::class)
        ->assertNotified(__('billing.notifications.payment_success'));
});

it('lets platform staff see and correct subscriptions', function () {
    $invoice = $this->company->billing()->invoices()->create([
        'company_id' => $this->company->id,
        'plan' => 'growth',
        'interval' => 'month',
        'currency' => 'USD',
        'amount' => '49.00',
        'status' => BillingInvoiceStatus::Paid,
        'gateway' => 'stripe',
    ]);
    $admin = User::factory()->superAdmin()->create();
    $this->actingAs($admin);
    Filament::setCurrentPanel('admin');

    Livewire::test(ListSubscriptions::class)->assertOk()->assertSee($this->company->name);
    Livewire::test(ListBillingInvoices::class)->assertOk()->assertSee($invoice->fresh()->number);

    Livewire::test(EditSubscription::class, ['record' => $this->company->billing()->id])
        ->fillForm(['plan' => 'business', 'status' => SubscriptionStatus::Active->value, 'current_period_end' => now()->addYear()->toDateTimeString()])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($this->company->billing()->fresh())
        ->plan->toBe('business')
        ->isPaid()->toBeTrue();
    expect(BillingInvoice::query()->count())->toBe(1);
});

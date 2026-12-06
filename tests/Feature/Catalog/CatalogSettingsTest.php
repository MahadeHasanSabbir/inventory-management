<?php

use App\Enums\CompanyRole;
use App\Filament\App\Resources\ExchangeRates\Pages\ManageExchangeRates;
use App\Filament\App\Resources\Units\Pages\ManageUnits;
use App\Models\ExchangeRate;
use App\Models\Product;
use App\Models\Unit;
use App\Models\User;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;

beforeEach(function () {
    [$this->company, $this->user] = companyWithMember(CompanyRole::Admin, ['base_currency' => 'BDT', 'timezone' => 'Asia/Dhaka']);
    $this->actingAs($this->user);
    inAppPanel($this->company);
});

it('adds an exchange rate and records who added it', function () {
    Livewire::test(ManageExchangeRates::class)
        ->callAction(CreateAction::class, ['currency' => 'USD', 'rate' => '121.5', 'effective_on' => '2026-12-01'])
        ->assertHasNoFormErrors();

    $rate = ExchangeRate::query()->sole();

    expect($rate->currency)->toBe('USD')
        ->and($rate->rate)->toBe('121.5000000000')
        ->and($rate->created_by)->toBe($this->user->id);
});

it('does not accept a rate for the base currency', function () {
    Livewire::test(ManageExchangeRates::class)
        ->callAction(CreateAction::class, ['currency' => 'BDT', 'rate' => '1', 'effective_on' => '2026-12-02'])
        ->assertHasFormErrors(['currency']);
});

it('does not allow two rates for a currency on one day', function () {
    ExchangeRate::factory()->create(['currency' => 'USD', 'effective_on' => '2026-12-01']);

    Livewire::test(ManageExchangeRates::class)
        ->callAction(CreateAction::class, ['currency' => 'USD', 'rate' => '120', 'effective_on' => '2026-12-01'])
        ->assertHasFormErrors(['effective_on']);
});

it('hides exchange rates from roles without access', function () {
    $staff = User::factory()->create();
    $this->company->addMember($staff, CompanyRole::Staff);

    $this->actingAs($staff)->get("/app/{$this->company->slug}/exchange-rates")->assertForbidden();
});

it('does not delete a unit that products use', function () {
    $used = Unit::factory()->create();
    $free = Unit::factory()->create();
    Product::factory()->create(['unit_id' => $used->id]);

    Livewire::test(ManageUnits::class)
        ->assertActionHidden(TestAction::make(DeleteAction::class)->table($used))
        ->assertActionVisible(TestAction::make(DeleteAction::class)->table($free));
});

it('gives catalog settings to managers but not to staff', function () {
    $manager = User::factory()->create();
    $staff = User::factory()->create();
    $this->company->addMember($manager, CompanyRole::Manager);
    $this->company->addMember($staff, CompanyRole::Staff);

    $this->actingAs($manager)->get("/app/{$this->company->slug}/categories")->assertOk();
    $this->actingAs($staff)->get("/app/{$this->company->slug}/categories")->assertForbidden();
});

it('renders every catalog page for an owner, in both languages', function (string $locale) {
    [$company, $owner] = companyWithMember(CompanyRole::Owner, ['default_locale' => $locale]);
    $product = asCompany($company, fn () => Product::factory()->withVariants(2)->create(['name' => ['en' => 'Tea', 'bn' => 'চা']]));

    $this->actingAs($owner);

    foreach (['products', 'products/create', "products/{$product->id}/edit", 'categories', 'brands', 'units', 'tax-rates', 'exchange-rates'] as $path) {
        $this->get("/app/{$company->slug}/{$path}")->assertOk();
    }
})->with(['en', 'bn']);

it('rejects a zero exchange rate', function () {
    Livewire::test(ManageExchangeRates::class)
        ->callAction(CreateAction::class, ['currency' => 'USD', 'rate' => '0', 'effective_on' => '2026-12-01'])
        ->assertHasFormErrors(['rate']);
});

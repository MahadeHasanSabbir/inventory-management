<?php

use App\Enums\CompanyRole;
use App\Filament\App\Pages\Tenancy\RegisterCompany;
use App\Models\Company;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;

beforeEach(function () {
    Filament::setCurrentPanel('app');
});

it('creates a company with the registering user as owner', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    Livewire::test(RegisterCompany::class)
        ->fillForm([
            'name' => 'Dhaka Traders',
            'country' => 'BD',
            'base_currency' => 'BDT',
            'timezone' => 'Asia/Dhaka',
            'default_locale' => 'bn',
        ])
        ->call('register')
        ->assertHasNoFormErrors();

    $company = Company::query()->where('name', 'Dhaka Traders')->sole();

    expect($company->slug)->toBe('dhaka-traders')
        ->and($company->billing_gateway)->toBe(Company::GATEWAY_SSLCOMMERZ)
        ->and($user->roleIn($company))->toBe(CompanyRole::Owner)
        ->and($user->hasCompanyPermission($company, 'company.update'))->toBeTrue()
        ->and($user->fresh()->last_company_id)->toBe($company->id)
        ->and($company->warehouses()->withoutGlobalScopes()->sole()->only(['code', 'is_default']))->toBe(['code' => 'MAIN', 'is_default' => true]);
});

it('fills currency and timezone from the country', function () {
    $this->actingAs(User::factory()->create());

    Livewire::test(RegisterCompany::class)
        ->fillForm(['country' => 'BD'])
        ->assertSchemaStateSet(['base_currency' => 'BDT', 'timezone' => 'Asia/Dhaka']);
});

it('uses Stripe outside Bangladesh', function () {
    expect(Company::gatewayFor('US', 'USD'))->toBe(Company::GATEWAY_STRIPE)
        ->and(Company::gatewayFor('BD', 'USD'))->toBe(Company::GATEWAY_STRIPE)
        ->and(Company::gatewayFor('BD', 'BDT'))->toBe(Company::GATEWAY_SSLCOMMERZ);
});

it('never gives a company a slug that collides with panel routes', function () {
    $company = Company::factory()->create(['name' => 'Profile']);
    $duplicate = Company::factory()->create(['name' => 'Acme']);
    $second = Company::factory()->create(['name' => 'Acme']);

    expect($company->slug)->not->toBe('profile')->toStartWith('profile-')
        ->and($duplicate->slug)->toBe('acme')
        ->and($second->slug)->not->toBe('acme');
});

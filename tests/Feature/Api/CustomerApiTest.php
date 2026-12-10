<?php

use App\Enums\ApiAbility;
use App\Enums\CompanyRole;
use App\Models\Company;
use App\Models\Customer;

beforeEach(function () {
    [$this->company] = companyWithMember(CompanyRole::Owner, ['base_currency' => 'BDT']);
    useCompany($this->company);
    $this->token = apiToken($this->company, [ApiAbility::CustomersWrite->value]);
});

it('creates a customer, then updates it by code', function () {
    api($this->token)->postJson('/api/v1/customers', ['code' => 'shop-881', 'name' => 'Rahim Store', 'email' => 'rahim@example.com'])
        ->assertCreated()
        ->assertJsonPath('data.code', 'SHOP-881')
        ->assertJsonPath('data.currency', 'BDT')
        ->assertJsonPath('data.is_active', true);

    api($this->token)->postJson('/api/v1/customers', ['code' => 'SHOP-881', 'name' => 'Rahim Store Ltd', 'currency' => 'usd', 'is_active' => null])
        ->assertOk()
        ->assertJsonPath('data.name', 'Rahim Store Ltd')
        ->assertJsonPath('data.currency', 'USD')
        // Left out or null: unchanged.
        ->assertJsonPath('data.email', 'rahim@example.com')
        ->assertJsonPath('data.is_active', true);

    expect(Customer::query()->count())->toBe(1);
});

it('validates customers', function () {
    api($this->token)->postJson('/api/v1/customers', ['code' => 'has space', 'email' => 'nope', 'currency' => 'ZZZ'])
        ->assertUnprocessable()
        ->assertJsonStructure(['error' => ['fields' => ['code', 'name', 'email']]]);

    api($this->token)->postJson('/api/v1/customers', ['code' => 'C1', 'name' => 'X', 'currency' => 'ZZZ'])
        ->assertUnprocessable()
        ->assertJsonStructure(['error' => ['fields' => ['currency']]]);
});

it('never touches another company’s customer with the same code', function () {
    $other = Company::factory()->create();
    $theirs = asCompany($other, fn () => Customer::factory()->create(['code' => 'SHOP-1', 'name' => 'Theirs']));

    api($this->token)->postJson('/api/v1/customers', ['code' => 'SHOP-1', 'name' => 'Mine'])->assertCreated();

    expect(Customer::withoutCompanyScope()->find($theirs->id)->name)->toBe('Theirs');
});

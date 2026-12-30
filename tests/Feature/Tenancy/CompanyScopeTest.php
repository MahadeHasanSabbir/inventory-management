<?php

use App\Jobs\Middleware\WithCompanyContext;
use App\Models\Company;
use App\Models\CompanyInvitation;
use App\Support\Tenancy\CurrentCompany;
use App\Support\Tenancy\MissingCompanyContext;

/*
| Tenant isolation for every model using BelongsToCompany.
| CompanyInvitation is the tenant model used to exercise the trait.
*/

beforeEach(function () {
    $this->companyA = Company::factory()->create();
    $this->companyB = Company::factory()->create();

    useCompany($this->companyA);
    $this->invitationA = CompanyInvitation::factory()->create(['email' => 'a@example.com']);

    useCompany($this->companyB);
    $this->invitationB = CompanyInvitation::factory()->create(['email' => 'b@example.com']);

    useCompany(null);
});

it('fails closed when no company is set', function () {
    CompanyInvitation::query()->get();
})->throws(MissingCompanyContext::class);

it('refuses to create tenant rows without a company', function () {
    CompanyInvitation::factory()->create();
})->throws(MissingCompanyContext::class);

it('only returns rows of the current company', function () {
    useCompany($this->companyA);

    expect(CompanyInvitation::query()->pluck('email')->all())->toBe(['a@example.com'])
        ->and(CompanyInvitation::query()->find($this->invitationB->id))->toBeNull();
});

it('fills company_id from the current company', function () {
    useCompany($this->companyB);

    $invitation = CompanyInvitation::factory()->create();

    expect($invitation->company_id)->toBe($this->companyB->id);
});

it('refuses to save a row into another company', function () {
    useCompany($this->companyA);

    CompanyInvitation::factory()->create(['company_id' => $this->companyB->id]);
})->throws(MissingCompanyContext::class);

it('refuses to update a row loaded across companies while another company is current', function () {
    $foreign = CompanyInvitation::withoutCompanyScope()->findOrFail($this->invitationB->id);

    useCompany($this->companyA);
    $foreign->email = 'changed@example.com';
    $foreign->save();
})->throws(MissingCompanyContext::class);

it('lets platform code opt out explicitly', function () {
    expect(CompanyInvitation::withoutCompanyScope()->count())->toBe(2);
});

it('restores the previous company after runAs', function () {
    $current = app(CurrentCompany::class);
    useCompany($this->companyA);

    $seen = $current->runAs($this->companyB, fn () => CompanyInvitation::query()->pluck('email')->all());

    expect($seen)->toBe(['b@example.com'])
        ->and($current->id())->toBe($this->companyA->id);
});

it('restores the context even when the callback throws', function () {
    $current = app(CurrentCompany::class);

    try {
        $current->runAs($this->companyB, fn () => throw new RuntimeException('boom'));
    } catch (RuntimeException) {
    }

    expect($current->has())->toBeFalse();
});

it('runs queued jobs as the company they were dispatched for', function () {
    $middleware = new WithCompanyContext($this->companyB->id);

    $seen = $middleware->handle(new stdClass, fn () => CompanyInvitation::query()->pluck('email')->all());

    expect($seen)->toBe(['b@example.com'])
        ->and(app(CurrentCompany::class)->has())->toBeFalse();
});

it('scopes permission checks to the current company team', function () {
    useCompany($this->companyA);

    expect(getPermissionsTeamId())->toBe($this->companyA->id);

    useCompany(null);

    expect(getPermissionsTeamId())->toBeNull();
});

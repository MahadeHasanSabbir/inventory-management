<?php

use App\Enums\CompanyRole;
use App\Filament\App\Resources\CompanyInvitations\Pages\ListCompanyInvitations;
use App\Models\Company;
use App\Models\CompanyInvitation;
use App\Models\User;
use Livewire\Livewire;

it('sends guests to the login page', function () {
    $this->get('/app')->assertRedirect('/app/login');
});

it('lets a member open their company', function () {
    [$company, $user] = companyWithMember(CompanyRole::Staff);

    $this->actingAs($user)->get("/app/{$company->slug}")->assertOk();

    expect($user->fresh()->last_company_id)->toBe($company->id);
});

it('opens the profile page, which has no company', function () {
    [, $user] = companyWithMember(CompanyRole::Staff);

    $this->actingAs($user)->get('/app/profile')->assertOk();
});

it('hides other companies from non-members', function () {
    [, $user] = companyWithMember();
    $other = Company::factory()->create();

    $this->actingAs($user)->get("/app/{$other->slug}")->assertNotFound();
});

it('blocks suspended companies', function () {
    [$company, $user] = companyWithMember();
    $company->forceFill(['suspended_at' => now()])->save();

    $this->actingAs($user)->get("/app/{$company->slug}")->assertNotFound();
});

it('asks users without a company to create one', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->get('/app')->assertRedirect('/app/new');
});

it('lists only the current company invitations', function () {
    [$companyA, $owner] = companyWithMember();
    $companyB = Company::factory()->create();

    useCompany($companyA);
    $mine = CompanyInvitation::factory()->create();
    useCompany($companyB);
    $theirs = CompanyInvitation::factory()->create();

    $this->actingAs($owner);
    inAppPanel($companyA);

    Livewire::test(ListCompanyInvitations::class)
        ->assertCanSeeTableRecords([$mine])
        ->assertCanNotSeeTableRecords([$theirs]);
});

it('hides the team pages from roles without members.view', function () {
    [$company, $cashier] = companyWithMember(CompanyRole::Cashier);

    $this->actingAs($cashier)->get("/app/{$company->slug}/team")->assertForbidden();
    $this->actingAs($cashier)->get("/app/{$company->slug}/invitations")->assertForbidden();
    // Filament answers 404 (not 403) for a tenant profile the user cannot edit.
    $this->actingAs($cashier)->get("/app/{$company->slug}/profile")->assertNotFound();
});

it('keeps regular users out of the platform panel', function () {
    [, $user] = companyWithMember();

    $this->actingAs($user)->get('/admin')->assertForbidden();
});

it('makes super admins set up MFA before using the platform panel', function () {
    $admin = User::factory()->superAdmin()->create();

    $this->actingAs($admin)->get('/admin')
        ->assertRedirect('/admin/multi-factor-authentication/set-up');
});

it('offers each MFA method\'s set-up as a button, not a plain link', function () {
    $admin = User::factory()->superAdmin()->create();

    $html = $this->actingAs($admin)->get('/admin/multi-factor-authentication/set-up')->assertOk()->getContent();

    // Filament renders button-style actions with fi-btn and link-style ones with fi-link.
    expect(preg_match_all('/<button[^>]*class="[^"]*\bfi-btn\b[^"]*"[^>]*wire:click="mountAction\(\'setUp(App|Email)Authentication/', $html))->toBe(2);
});

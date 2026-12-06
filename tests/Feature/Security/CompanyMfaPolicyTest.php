<?php

use App\Enums\CompanyRole;
use App\Models\User;

beforeEach(function () {
    [$this->company, $this->owner] = companyWithMember(CompanyRole::Owner);
    $this->cashier = User::factory()->create();
    $this->company->addMember($this->cashier, CompanyRole::Cashier);
});

it('does not force MFA by default', function () {
    $this->actingAs($this->owner)->get("/app/{$this->company->slug}")->assertOk();
});

it('forces MFA set-up for owners when the company requires it', function () {
    $this->company->forceFill(['settings' => ['security' => ['require_mfa_for_admins' => true]]])->save();

    $this->actingAs($this->owner)->get("/app/{$this->company->slug}")
        ->assertRedirect('/app/multi-factor-authentication/set-up');
});

it('lets owners with MFA through', function () {
    $this->company->forceFill(['settings' => ['security' => ['require_mfa_for_admins' => true]]])->save();
    $this->owner->forceFill(['has_email_authentication' => true])->save();

    $this->actingAs($this->owner)->get("/app/{$this->company->slug}")->assertOk();
});

it('does not force MFA on non-privileged roles', function () {
    $this->company->forceFill(['settings' => ['security' => ['require_mfa_for_admins' => true]]])->save();

    $this->actingAs($this->cashier)->get("/app/{$this->company->slug}")->assertOk();
});

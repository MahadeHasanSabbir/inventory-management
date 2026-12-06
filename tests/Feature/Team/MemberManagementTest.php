<?php

use App\Actions\Team\ChangeMemberRole;
use App\Actions\Team\RemoveMember;
use App\Actions\Team\TeamActionException;
use App\Enums\CompanyRole;
use App\Models\User;

beforeEach(function () {
    [$this->company, $this->owner] = companyWithMember(CompanyRole::Owner);

    $this->admin = User::factory()->create();
    $this->company->addMember($this->admin, CompanyRole::Admin);

    $this->staff = User::factory()->create();
    $this->company->addMember($this->staff, CompanyRole::Staff);
});

it('lets an admin change a staff role', function () {
    app(ChangeMemberRole::class)($this->company, $this->admin, $this->staff, CompanyRole::Manager);

    expect($this->staff->roleIn($this->company))->toBe(CompanyRole::Manager);
});

it('keeps one role per company and leaves other companies alone', function () {
    [$otherCompany] = companyWithMember();
    $otherCompany->addMember($this->staff, CompanyRole::Viewer);

    app(ChangeMemberRole::class)($this->company, $this->admin, $this->staff, CompanyRole::Cashier);

    expect($this->staff->roleIn($this->company))->toBe(CompanyRole::Cashier)
        ->and($this->staff->roleIn($otherCompany))->toBe(CompanyRole::Viewer);
});

it('only lets owners grant ownership', function () {
    app(ChangeMemberRole::class)($this->company, $this->admin, $this->staff, CompanyRole::Owner);
})->throws(TeamActionException::class);

it('lets owners grant ownership', function () {
    app(ChangeMemberRole::class)($this->company, $this->owner, $this->staff, CompanyRole::Owner);

    expect($this->staff->roleIn($this->company))->toBe(CompanyRole::Owner);
});

it('does not let admins demote or remove an owner', function () {
    expect(fn () => app(ChangeMemberRole::class)($this->company, $this->admin, $this->owner, CompanyRole::Staff))
        ->toThrow(TeamActionException::class)
        ->and(fn () => app(RemoveMember::class)($this->company, $this->admin, $this->owner))
        ->toThrow(TeamActionException::class);
});

it('does not let users change their own role or remove themselves', function () {
    expect(fn () => app(ChangeMemberRole::class)($this->company, $this->owner, $this->owner, CompanyRole::Staff))
        ->toThrow(TeamActionException::class)
        ->and(fn () => app(RemoveMember::class)($this->company, $this->owner, $this->owner))
        ->toThrow(TeamActionException::class);
});

it('does not let staff manage members', function () {
    app(RemoveMember::class)($this->company, $this->staff, $this->admin);
})->throws(TeamActionException::class);

it('removes a member and their role', function () {
    $this->staff->forceFill(['last_company_id' => $this->company->id])->save();

    app(RemoveMember::class)($this->company, $this->admin, $this->staff);

    $staff = $this->staff->fresh();

    expect($staff->belongsToCompany($this->company))->toBeFalse()
        ->and($staff->roleIn($this->company))->toBeNull()
        ->and($staff->last_company_id)->toBeNull();
});

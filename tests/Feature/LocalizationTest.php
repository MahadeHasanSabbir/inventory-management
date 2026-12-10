<?php

use App\Enums\CompanyRole;
use App\Models\User;

it('uses the company default language when the user has none', function () {
    [$company, $user] = companyWithMember(CompanyRole::Staff, ['default_locale' => 'bn']);

    $this->actingAs($user)->get("/app/{$company->slug}")->assertOk();

    expect(app()->getLocale())->toBe('bn');
});

it('prefers the user language over the company default', function () {
    [$company, $user] = companyWithMember(CompanyRole::Staff, ['default_locale' => 'bn']);
    $user->forceFill(['locale' => 'en'])->save();

    $this->actingAs($user)->get("/app/{$company->slug}")->assertOk();

    expect(app()->getLocale())->toBe('en');
});

it('saves the chosen language for signed-in users', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->post('/locale/bn')->assertRedirect();

    expect($user->fresh()->locale)->toBe('bn');
});

it('rejects unsupported languages', function () {
    $this->post('/locale/xx')->assertNotFound();
});

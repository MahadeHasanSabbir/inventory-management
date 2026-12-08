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

it('has a Bangla translation for every English app string', function () {
    $files = ['admin', 'catalog', 'company', 'currency', 'inventory', 'navigation', 'profile', 'pos', 'purchasing', 'roles', 'sales', 'team', 'tenancy'];

    foreach ($files as $file) {
        $en = array_keys(Arr::dot(require lang_path("en/{$file}.php")));
        $bn = array_keys(Arr::dot(require lang_path("bn/{$file}.php")));

        expect(array_values(array_diff($en, $bn)))->toBe([], "lang/bn/{$file}.php is missing keys");
    }
});

<?php

use App\Enums\CompanyRole;
use App\Http\Middleware\EnsureCompanyMfaPolicy;
use App\Models\User;
use Illuminate\Auth\Middleware\EnsureEmailIsVerified;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;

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

it('forces MFA set-up for PDFs too', function () {
    $this->company->forceFill(['settings' => ['security' => ['require_mfa_for_admins' => true]]])->save();

    $this->actingAs($this->owner)->get("/app/{$this->company->slug}/labels")
        ->assertRedirect('/app/multi-factor-authentication/set-up');
});

it('checks the verified email and MFA on every company route', function () {
    $routes = collect(Route::getRoutes()->getRoutes())
        ->filter(fn (RoutingRoute $route): bool => str_starts_with($route->uri(), 'app/{tenant'));

    $unchecked = $routes->reject(function (RoutingRoute $route): bool {
        $middleware = implode(' ', Route::gatherRouteMiddleware($route));

        return str_contains($middleware, EnsureEmailIsVerified::class) && str_contains($middleware, EnsureCompanyMfaPolicy::class);
    });

    expect($routes)->not->toBeEmpty()
        ->and($unchecked->map(fn (RoutingRoute $route): string => $route->uri())->values()->all())->toBe([]);
});

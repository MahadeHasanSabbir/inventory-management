<?php

use App\Enums\ApiAbility;
use App\Enums\CompanyRole;
use App\Enums\SubscriptionStatus;
use App\Models\Company;
use App\Models\Product;
use App\Models\SalesOrder;
use App\Models\User;
use App\Models\Warehouse;
use Laravel\Sanctum\PersonalAccessToken;

beforeEach(function () {
    [$this->company] = companyWithMember(CompanyRole::Owner);
    useCompany($this->company);
    $this->warehouse = Warehouse::factory()->create();
});

it('refuses requests without a valid token', function () {
    $this->getJson('/api/v1/products')
        ->assertUnauthorized()
        ->assertExactJson(['error' => ['code' => 'unauthenticated', 'message' => __('api.errors.unauthenticated')]]);

    api('1|not-a-real-token')->getJson('/api/v1/products')->assertUnauthorized();
});

it('refuses expired and revoked tokens', function () {
    $expired = apiToken($this->company, expiresAt: now()->subMinute());
    api($expired)->getJson('/api/v1/products')->assertUnauthorized();

    $token = apiToken($this->company);
    api($token)->getJson('/api/v1/products')->assertOk();

    $this->company->tokens()->delete();
    api($token)->getJson('/api/v1/products')->assertUnauthorized();
});

it('only accepts tokens owned by a company, not by a user', function () {
    $user = User::factory()->create();
    $token = PersonalAccessToken::query()->forceCreate([
        'tokenable_type' => $user->getMorphClass(),
        'tokenable_id' => $user->id,
        'name' => 'user token',
        'token' => hash('sha256', 'user-token-secret'),
        'abilities' => ['*'],
    ]);

    api($token->id.'|user-token-secret')->getJson('/api/v1/products')->assertUnauthorized();
});

it('needs the ability for each route', function () {
    $token = apiToken($this->company, [ApiAbility::CatalogRead->value]);

    api($token)->getJson('/api/v1/products')->assertOk();
    api($token)->getJson('/api/v1/orders')
        ->assertForbidden()
        ->assertJsonPath('error.code', 'missing_ability');
    api($token)->postJson('/api/v1/customers', ['code' => 'C1', 'name' => 'Someone'])->assertForbidden();
});

it('refuses suspended companies and plans without the API', function () {
    $token = apiToken($this->company);

    onPlan($this->company, 'growth');
    api($token)->getJson('/api/v1/products')->assertForbidden()->assertJsonPath('error.code', 'feature_missing');

    onPlan($this->company, 'business');
    $this->company->forceFill(['suspended_at' => now()])->save();
    api($token)->getJson('/api/v1/products')->assertForbidden()->assertJsonPath('error.code', 'company_suspended');
});

it('lets a read-only company read and check carts, but not write', function () {
    onPlan($this->company, 'business', until: '-30 days', status: SubscriptionStatus::PastDue);
    expect($this->company->fresh()->billing()->isLocked())->toBeTrue();
    $token = apiToken($this->company);

    api($token)->getJson('/api/v1/products')->assertOk();
    api($token)->postJson('/api/v1/stock/check', ['items' => [['sku' => 'NOPE', 'quantity' => 1]]])->assertOk();
    api($token)->postJson('/api/v1/customers', ['code' => 'C1', 'name' => 'Someone'])
        ->assertForbidden()
        ->assertJsonPath('error.code', 'read_only');
});

it('keeps each company to its own data', function () {
    $other = Company::factory()->create();
    $theirs = asCompany($other, fn () => Product::factory()->withVariants()->create());
    $theirOrder = asCompany($other, function () {
        $warehouse = Warehouse::factory()->create();

        return SalesOrder::query()->forceCreate([
            'warehouse_id' => $warehouse->id, 'currency' => 'USD', 'ordered_on' => today(), 'channel' => 'api',
        ]);
    });
    $mine = Product::factory()->withVariants()->create();

    $token = apiToken($this->company);

    api($token)->getJson('/api/v1/products')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $mine->id);
    api($token)->getJson("/api/v1/products/{$theirs->id}")->assertNotFound()->assertJsonPath('error.code', 'not_found');
    api($token)->getJson("/api/v1/variants/{$theirs->variants()->withoutGlobalScopes()->first()->id}/availability")->assertNotFound();
    api($token)->getJson("/api/v1/orders/{$theirOrder->id}")->assertNotFound();
    api($token)->postJson("/api/v1/orders/{$theirOrder->id}/cancel")->assertNotFound();
});

it('limits requests per token by plan', function () {
    config(['plans.plans.business.api_requests_per_minute' => 2]);
    $token = apiToken($this->company);

    api($token)->getJson('/api/v1/categories')->assertOk()->assertHeader('X-RateLimit-Limit', '2');
    api($token)->getJson('/api/v1/categories')->assertOk();
    api($token)->getJson('/api/v1/categories')
        ->assertStatus(429)
        ->assertJsonPath('error.code', 'too_many_requests');

    // Another token has its own allowance.
    api(apiToken($this->company))->getJson('/api/v1/categories')->assertOk();
});

it('answers in the requested language', function () {
    $token = apiToken($this->company);

    api($token)->getJson('/api/v1/orders/999999?locale=bn')->assertNotFound()->assertJsonPath('error.message', __('api.errors.not_found', locale: 'bn'));
    api($token)->withHeader('Accept-Language', 'bn-BD,bn;q=0.9')->getJson('/api/v1/orders/999999')->assertJsonPath('error.message', __('api.errors.not_found', locale: 'bn'));
    api($token)->withHeader('Accept-Language', 'fr-FR')->getJson('/api/v1/orders/999999')->assertJsonPath('error.message', __('api.errors.not_found', locale: 'en'));
});

it('records when a token was last used', function () {
    $token = apiToken($this->company);

    api($token)->getJson('/api/v1/categories')->assertOk();

    expect($this->company->tokens()->first()->last_used_at)->not->toBeNull();
});

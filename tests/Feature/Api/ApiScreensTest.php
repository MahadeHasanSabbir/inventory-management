<?php

use App\Enums\CompanyRole;
use App\Enums\WebhookDeliveryStatus;
use App\Filament\App\Pages\ApiTokens;
use App\Filament\App\Resources\WebhookEndpoints\Pages\CreateWebhookEndpoint;
use App\Filament\App\Resources\WebhookEndpoints\Pages\EditWebhookEndpoint;
use App\Filament\App\Resources\WebhookEndpoints\Pages\ListWebhookEndpoints;
use App\Filament\App\Resources\WebhookEndpoints\RelationManagers\DeliveriesRelationManager;
use App\Jobs\DeliverWebhook;
use App\Models\User;
use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use App\Webhooks\WebhookUrlGuard;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;
use Livewire\Livewire;

beforeEach(function () {
    [$this->company, $this->owner] = companyWithMember(CompanyRole::Owner);
    $this->actingAs($this->owner);
    inAppPanel($this->company);
    WebhookUrlGuard::resolveUsing(fn (string $host): array => $host === 'internal.example' ? ['192.168.1.20'] : ['93.184.216.34']);
});

afterEach(fn () => WebhookUrlGuard::resolveUsing(null));

it('creates a token, shows it once, and works with the API', function () {
    $this->get(ApiTokens::getUrl())->assertOk()->assertSee(__('api.tokens.empty'));

    $page = Livewire::test(ApiTokens::class)
        ->callAction(TestAction::make('create')->table(), ['name' => 'Web shop', 'abilities' => ['catalog:read'], 'expires_in' => 30])
        ->assertHasNoActionErrors()
        ->assertActionMounted('showToken');

    $plain = $page->instance()->mountedActions[0]['arguments']['token'];
    $token = PersonalAccessToken::query()->sole();

    expect($token->tokenable->is($this->company))->toBeTrue()
        ->and($token->name)->toBe('Web shop')
        ->and($token->abilities)->toBe(['catalog:read'])
        ->and($token->expires_at->toDateString())->toBe(now()->addDays(30)->toDateString())
        ->and($plain)->toStartWith($token->id.'|');

    api($plain)->getJson('/api/v1/categories')->assertOk();
});

it('revokes tokens', function () {
    $plain = apiToken($this->company);
    $token = PersonalAccessToken::query()->sole();

    Livewire::test(ApiTokens::class)
        ->assertCanSeeTableRecords([$token])
        ->callAction(TestAction::make('revoke')->table($token));

    expect(PersonalAccessToken::query()->count())->toBe(0);
    api($plain)->getJson('/api/v1/categories')->assertUnauthorized();
});

it('lists only the current company’s tokens', function () {
    [$other] = companyWithMember();
    apiToken($other);
    apiToken($this->company);

    Livewire::test(ApiTokens::class)->assertCountTableRecords(1);
});

it('keeps tokens and webhooks to owners and admins on plans with them', function () {
    $this->actingAs(memberWith($this->company, CompanyRole::Manager));
    $this->get(ApiTokens::getUrl())->assertForbidden();
    $this->get(ListWebhookEndpoints::getUrl())->assertForbidden();

    $this->actingAs(memberWith($this->company, CompanyRole::Admin));
    $this->get(ApiTokens::getUrl())->assertOk();
    $this->get(ListWebhookEndpoints::getUrl())->assertOk();

    onPlan($this->company, 'growth');
    $this->actingAs(User::query()->find($this->owner->id));
    $this->get(ApiTokens::getUrl())->assertForbidden();
    $this->get(ListWebhookEndpoints::getUrl())->assertForbidden();
});

it('adds a webhook endpoint with a signing secret', function () {
    Livewire::test(CreateWebhookEndpoint::class)
        ->fillForm(['url' => 'https://shop.example/hooks', 'events' => ['stock.changed', 'order.status_changed']])
        ->call('create')
        ->assertHasNoFormErrors();

    $endpoint = WebhookEndpoint::query()->sole();
    expect($endpoint->events)->toBe(['stock.changed', 'order.status_changed'])
        ->and($endpoint->secret)->toStartWith(WebhookEndpoint::SECRET_PREFIX)
        ->and($endpoint->getRawOriginal('secret'))->not->toContain(WebhookEndpoint::SECRET_PREFIX);

    Livewire::test(EditWebhookEndpoint::class, ['record' => $endpoint->getRouteKey()])
        ->assertFormSet(['secret' => $endpoint->secret])
        ->callAction('rotateSecret');

    expect($endpoint->fresh()->secret)->not->toBe($endpoint->secret);
});

it('refuses endpoints on private networks or without https', function (string $url) {
    Livewire::test(CreateWebhookEndpoint::class)
        ->fillForm(['url' => $url, 'events' => ['stock.changed']])
        ->call('create')
        ->assertHasFormErrors(['url']);

    expect(WebhookEndpoint::query()->count())->toBe(0);
})->with(['https://internal.example/hooks', 'http://shop.example/hooks', 'https://127.0.0.1/hooks']);

it('shows deliveries and resends one', function () {
    Queue::fake([DeliverWebhook::class]);
    $endpoint = WebhookEndpoint::query()->create(['url' => 'https://shop.example/hooks', 'events' => ['stock.changed']]);
    $delivery = WebhookDelivery::query()->create(['webhook_endpoint_id' => $endpoint->id, 'uuid' => (string) Str::uuid(), 'event' => 'stock.changed', 'payload' => ['id' => 'x']]);
    $delivery->forceFill(['status' => WebhookDeliveryStatus::Failed, 'attempts' => 8, 'response_status' => 500])->save();

    Livewire::test(DeliveriesRelationManager::class, ['ownerRecord' => $endpoint, 'pageClass' => EditWebhookEndpoint::class])
        ->assertCanSeeTableRecords([$delivery])
        ->callAction(TestAction::make('resend')->table($delivery));

    expect($delivery->fresh())
        ->status->toBe(WebhookDeliveryStatus::Pending)
        ->attempts->toBe(0);
    Queue::assertPushed(DeliverWebhook::class, fn (DeliverWebhook $job): bool => $job->deliveryId === $delivery->id);
});

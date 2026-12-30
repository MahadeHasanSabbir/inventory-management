<?php

use App\Actions\Sales\ConfirmSalesOrder;
use App\Enums\CompanyRole;
use App\Enums\SalesOrderStatus;
use App\Enums\WebhookDeliveryStatus;
use App\Enums\WebhookEvent;
use App\Jobs\DeliverWebhook;
use App\Models\Company;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\SalesOrder;
use App\Models\Warehouse;
use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use App\Webhooks\WebhookSignature;
use App\Webhooks\WebhookUrlGuard;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    [$this->company] = companyWithMember(CompanyRole::Owner);
    useCompany($this->company);
    $this->main = Warehouse::factory()->create(['code' => 'MAIN']);
    // shop.example resolves to a public address.
    WebhookUrlGuard::resolveUsing(fn (string $host): array => $host === 'internal.example' ? ['10.0.0.5'] : ['93.184.216.34']);
    Queue::fake([DeliverWebhook::class]);
});

afterEach(fn () => WebhookUrlGuard::resolveUsing(null));

function endpoint(array $events = ['stock.changed', 'product.updated', 'order.status_changed'], array $attributes = []): WebhookEndpoint
{
    return WebhookEndpoint::query()->create(['url' => 'https://shop.example/hooks', 'events' => $events, ...$attributes]);
}

/**
 * Run the queued delivery jobs once.
 */
function deliverQueued(): void
{
    Queue::assertPushed(DeliverWebhook::class);

    foreach (Queue::pushed(DeliverWebhook::class) as $job) {
        app()->call([$job, 'handle']);
    }
}

it('sends one stock.changed per item per transaction, after the commit', function () {
    $endpoint = endpoint(['stock.changed']);
    $variant = stockItem();

    DB::transaction(function () use ($variant): void {
        receiveStock($variant, $this->main, '5');
        receiveStock($variant, $this->main, '3');

        expect(WebhookDelivery::query()->count())->toBe(0);
    });

    $delivery = WebhookDelivery::query()->sole();

    expect($delivery->webhook_endpoint_id)->toBe($endpoint->id)
        ->and($delivery->event)->toBe('stock.changed')
        ->and($delivery->payload['id'])->toBe($delivery->uuid)
        ->and($delivery->payload['data']['sku'])->toBe($variant->sku)
        ->and($delivery->payload['data']['availability']['total'])->toBe('8.000');

    Queue::assertPushed(DeliverWebhook::class, 1);
});

it('sends nothing for work that rolled back', function () {
    endpoint();
    $variant = stockItem();
    WebhookDelivery::query()->delete();

    try {
        DB::transaction(function () use ($variant): void {
            receiveStock($variant, $this->main, '5');
            throw new RuntimeException('boom');
        });
    } catch (RuntimeException) {
    }

    expect(WebhookDelivery::query()->count())->toBe(0);
});

it('signs deliveries and records the answer', function () {
    $endpoint = endpoint(['stock.changed']);
    receiveStock(stockItem(), $this->main, '1');
    Http::fake(['shop.example/*' => Http::response('ok', 200)]);

    deliverQueued();

    Http::assertSent(function (HttpRequest $request) use ($endpoint): bool {
        return $request->url() === 'https://shop.example/hooks'
            && $request->hasHeader('X-Webhook-Event', 'stock.changed')
            && WebhookSignature::verify($endpoint->secret, $request->header(WebhookSignature::HEADER)[0], $request->body())
            && json_decode($request->body(), true)['id'] === $request->header('X-Webhook-Id')[0];
    });

    $delivery = WebhookDelivery::query()->sole();
    expect($delivery->status)->toBe(WebhookDeliveryStatus::Succeeded)
        ->and($delivery->attempts)->toBe(1)
        ->and($delivery->response_status)->toBe(200)
        ->and($endpoint->fresh()->last_succeeded_at)->not->toBeNull();
});

it('retries failed deliveries and gives up after the last attempt', function () {
    config(['webhooks.max_attempts' => 2]);
    endpoint(['stock.changed']);
    receiveStock(stockItem(), $this->main, '1');
    Http::fake(['shop.example/*' => Http::response('nope', 500)]);

    $job = Queue::pushed(DeliverWebhook::class)->first();
    $job->withFakeQueueInteractions();

    app()->call([$job, 'handle']);
    $job->assertReleased(delay: 60);
    expect(WebhookDelivery::query()->sole()->status)->toBe(WebhookDeliveryStatus::Pending);

    $retry = (new DeliverWebhook($job->companyId, $job->deliveryId))->withFakeQueueInteractions();
    app()->call([$retry, 'handle']);
    $retry->assertNotReleased();

    $delivery = WebhookDelivery::query()->sole();
    expect($delivery->status)->toBe(WebhookDeliveryStatus::Failed)
        ->and($delivery->attempts)->toBe(2)
        ->and($delivery->response_status)->toBe(500)
        ->and($delivery->error)->toBe(__('api.delivery_errors.http_status', ['status' => 500]));
});

it('refuses to call private networks, at once and without retrying', function () {
    endpoint(['stock.changed'], ['url' => 'https://internal.example/hooks']);
    receiveStock(stockItem(), $this->main, '1');
    Http::fake();

    $job = Queue::pushed(DeliverWebhook::class)->first()->withFakeQueueInteractions();
    app()->call([$job, 'handle']);

    $job->assertNotReleased();
    Http::assertNothingSent();
    expect(WebhookDelivery::query()->sole())
        ->status->toBe(WebhookDeliveryStatus::Failed)
        ->error->toBe(__('api.webhook_url_errors.private'));
});

it('checks webhook URLs', function (string $url, ?string $problem) {
    expect(WebhookUrlGuard::problem($url))->toBe($problem === null ? null : __('api.webhook_url_errors.'.$problem));
})->with([
    'public https' => ['https://shop.example/hooks', null],
    'plain http' => ['http://shop.example/hooks', 'https_required'],
    'private host' => ['https://internal.example/hooks', 'private'],
    'loopback ip' => ['https://127.0.0.1/hooks', 'private'],
    'metadata ip' => ['https://169.254.169.254/latest', 'private'],
    'ipv6 loopback' => ['https://[::1]/hooks', 'private'],
    'nat64 loopback' => ['https://[64:ff9b::7f00:1]/hooks', 'private'],
    'nat64 metadata ip' => ['https://[64:ff9b::a9fe:a9fe]/latest', 'private'],
    'nat64 public ip' => ['https://[64:ff9b::808:808]/hooks', null],
    'local nat64' => ['https://[64:ff9b:1::a00:5]/hooks', 'private'],
    'multicast' => ['https://224.0.0.1/hooks', 'private'],
    'ipv6 multicast' => ['https://[ff02::1]/hooks', 'private'],
    'public ipv6' => ['https://[2606:4700:4700::1111]/hooks', null],
    'credentials' => ['https://user:pass@shop.example/', 'invalid'],
    'letters another program may read differently' => ['https://bücher.example/hooks', 'host_characters'],
    'the same host in ASCII' => ['https://xn--bcher-kva.example/hooks', null],
    'percent-encoded host' => ['https://ex%61mple.com/hooks', 'host_characters'],
    'full-width digits' => ['https://１２７.0.0.1/hooks', 'host_characters'],
]);

it('allows http and private hosts only when configured (local development)', function () {
    config(['webhooks.allow_http' => true, 'webhooks.allow_private_hosts' => true]);

    expect(WebhookUrlGuard::problem('http://127.0.0.1:8001/hooks'))->toBeNull();
});

it('sends product.updated for changes a shop shows, not for internal ones', function () {
    endpoint(['product.updated']);
    $product = Product::factory()->create(['name' => ['en' => 'Tea', 'bn' => 'চা']]);
    $variant = ProductVariant::factory()->for($product)->create(['sku' => 'TEA-1', 'price' => '10']);

    $first = WebhookDelivery::query()->get();
    expect($first)->toHaveCount(2); // created product, then created variant (separate statements)

    WebhookDelivery::query()->delete();
    $variant->update(['reorder_point' => '5', 'cost' => '3']);
    expect(WebhookDelivery::query()->count())->toBe(0);

    DB::transaction(function () use ($product, $variant): void {
        $variant->update(['price' => '12']);
        $product->update(['is_active' => false]);
    });

    $delivery = WebhookDelivery::query()->sole();
    expect($delivery->payload['data']['deleted'])->toBeFalse()
        ->and($delivery->payload['data']['product']['is_active'])->toBeFalse()
        ->and($delivery->payload['data']['product']['translations']['name'])->toEqualCanonicalizing(['en' => 'Tea', 'bn' => 'চা'])
        ->and($delivery->payload['data']['product']['variants'][0]['price']['amount'])->toBe('12.00');

    WebhookDelivery::query()->delete();
    $product->delete();
    expect(WebhookDelivery::query()->sole()->payload['data']['deleted'])->toBeTrue();
});

it('sends order.status_changed with the status before', function () {
    endpoint(['order.status_changed']);
    $variant = stockItem();
    receiveStock($variant, $this->main, '5');
    $order = SalesOrder::query()->create(['warehouse_id' => $this->main->id, 'currency' => 'USD', 'ordered_on' => today()]);
    $order->items()->create(['product_variant_id' => $variant->id, 'quantity' => '1', 'unit_price' => '10']);

    app(ConfirmSalesOrder::class)($order, null);

    $delivery = WebhookDelivery::query()->sole();
    expect($delivery->payload['data']['previous_status'])->toBe('draft')
        ->and($delivery->payload['data']['order']['status'])->toBe(SalesOrderStatus::Confirmed->value)
        ->and($delivery->payload['data']['order']['items'][0]['sku'])->toBe($variant->sku);
});

it('only sends to active endpoints subscribed to the event, of plans with webhooks', function () {
    endpoint(['product.updated']);
    endpoint(['stock.changed'], ['is_active' => false]);
    receiveStock(stockItem(), $this->main, '1');

    expect(WebhookDelivery::query()->where('event', 'stock.changed')->count())->toBe(0);

    endpoint(['stock.changed']);
    onPlan($this->company, 'growth');
    useCompany($this->company->fresh());
    receiveStock(stockItem(), $this->main, '1');

    expect(WebhookDelivery::query()->where('event', 'stock.changed')->count())->toBe(0);
});

it('keeps endpoints and deliveries per company', function () {
    $other = Company::factory()->create();
    asCompany($other, fn () => endpoint(['stock.changed']));

    receiveStock(stockItem(), $this->main, '1');

    expect(WebhookDelivery::withoutCompanyScope()->count())->toBe(0);
});

it('prunes old delivery logs across companies', function () {
    $endpoint = endpoint(['stock.changed']);
    receiveStock(stockItem(), $this->main, '1');
    WebhookDelivery::query()->update(['created_at' => now()->subDays(31)]);
    useCompany(null);

    $this->artisan('model:prune', ['--model' => [WebhookDelivery::class]])->assertSuccessful();

    expect(WebhookDelivery::withoutCompanyScope()->count())->toBe(0)
        ->and(WebhookEndpoint::withoutCompanyScope()->whereKey($endpoint->id)->exists())->toBeTrue();
});

it('lists every event in the enum', function () {
    expect(WebhookEvent::values())->toBe(['stock.changed', 'product.updated', 'order.status_changed', 'shop.updated', 'order.delivery_changed']);
});

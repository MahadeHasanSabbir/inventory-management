<?php

use App\Actions\Sales\IdempotencyConflict;
use App\Enums\ApiAbility;
use App\Enums\CompanyRole;
use App\Enums\SalesChannel;
use App\Enums\TrackingMode;
use App\Models\Batch;
use App\Models\Company;
use App\Models\Customer;
use App\Models\ExchangeRate;
use App\Models\ProductVariant;
use App\Models\SalesOrder;
use App\Models\StockLevel;
use App\Models\StockMovement;
use App\Models\StockReservation;
use App\Models\TaxRate;
use App\Models\Warehouse;
use App\Support\Errors\UserFacingException;
use App\Support\Money\MoneyFormatter;
use Brick\Money\Money;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    [$this->company] = companyWithMember(CompanyRole::Owner, ['base_currency' => 'BDT']);
    useCompany($this->company);
    $this->main = Warehouse::factory()->create(['code' => 'MAIN']);
    $this->tea = stockItem(variant: ['sku' => 'TEA-100', 'price' => '450']);
    receiveStock($this->tea, $this->main, '10');
    $this->token = apiToken($this->company, [ApiAbility::OrdersRead->value, ApiAbility::OrdersWrite->value]);
});

/**
 * POST /api/v1/orders with an idempotency key.
 *
 * @param  array<string, mixed>  $body
 */
function placeOrder(array $body, ?string $key = 'order-1'): TestResponse
{
    $request = api(test()->token);

    return ($key === null ? $request : $request->withHeader('Idempotency-Key', $key))->postJson('/api/v1/orders', $body);
}

function reservedOf(ProductVariant $variant): string
{
    return (string) StockLevel::query()->where('product_variant_id', $variant->id)->sum('reserved');
}

it('places an order that reserves stock at catalog prices with the product tax', function () {
    $this->tea->product->update(['tax_rate_id' => TaxRate::factory()->create(['rate' => '10'])->id]);
    $customer = Customer::factory()->create(['code' => 'SHOP-881']);

    $response = placeOrder([
        'external_ref' => 'WEB-10042',
        'customer_code' => 'shop-881',
        'note' => 'Gift wrap',
        'items' => [['sku' => 'TEA-100', 'quantity' => 2]],
    ])->assertCreated()
        ->assertJsonPath('data.channel', 'api')
        ->assertJsonPath('data.status', 'confirmed')
        ->assertJsonPath('data.external_ref', 'WEB-10042')
        ->assertJsonPath('data.customer.code', 'SHOP-881')
        ->assertJsonPath('data.warehouse.code', 'MAIN')
        ->assertJsonPath('data.items.0.unit_price', '450.000000')
        ->assertJsonPath('data.items.0.tax_rate', '10.0000')
        ->assertJsonPath('data.subtotal.amount', '900.00')
        ->assertJsonPath('data.tax_total.amount', '90.00')
        ->assertJsonPath('data.total.amount', '990.00')
        ->assertJsonPath('data.total.currency', 'BDT')
        ->assertJsonPath('data.total.formatted', MoneyFormatter::format(Money::of('990', 'BDT')));

    $order = SalesOrder::query()->findOrFail($response->json('data.id'));

    expect($order->channel)->toBe(SalesChannel::Api)
        ->and($order->customer_id)->toBe($customer->id)
        ->and($order->created_by)->toBeNull()
        ->and($order->confirmed_by)->toBeNull()
        ->and(reservedOf($this->tea))->toBe('2.000');
});

it('takes the shop’s prices and discounts, in the order currency', function () {
    ExchangeRate::factory()->create(['currency' => 'USD', 'rate' => '120']);

    placeOrder([
        'currency' => 'USD',
        'items' => [
            ['variant_id' => $this->tea->id, 'quantity' => 1],
            ['variant_id' => $this->tea->id, 'quantity' => 1, 'unit_price' => '4.20', 'discount_rate' => 10],
        ],
    ])->assertCreated()
        ->assertJsonPath('data.currency', 'USD')
        ->assertJsonPath('data.exchange_rate', '120.0000000000')
        // 450 BDT at 120 per USD.
        ->assertJsonPath('data.items.0.unit_price', '3.750000')
        ->assertJsonPath('data.items.1.unit_price', '4.200000')
        ->assertJsonPath('data.items.1.line_total.amount', '3.78')
        ->assertJsonPath('data.total.amount', '7.53');
});

it('uses the customer currency when none is given', function () {
    ExchangeRate::factory()->create(['currency' => 'USD', 'rate' => '120']);
    $customer = Customer::factory()->currency('USD')->create();

    placeOrder(['customer_id' => $customer->id, 'items' => [['sku' => 'TEA-100', 'quantity' => 1]]])
        ->assertCreated()
        ->assertJsonPath('data.currency', 'USD');
});

it('picks lots first-expiry-first-out', function () {
    $lotted = stockItem(TrackingMode::Batch, ['sku' => 'MILK']);
    $later = Batch::factory()->for($lotted, 'variant')->expiresOn(now()->addMonths(3)->toDateString())->create();
    $sooner = Batch::factory()->for($lotted, 'variant')->expiresOn(now()->addWeek()->toDateString())->create();
    receiveStock($lotted, $this->main, '5', $later);
    receiveStock($lotted, $this->main, '2', $sooner);

    $id = placeOrder(['items' => [['sku' => 'MILK', 'quantity' => 3]]])->assertCreated()->json('data.id');

    expect(StockReservation::query()->where('reference_id', $id)->pluck('quantity', 'batch_id')->all())
        ->toEqual([$sooner->id => '2.000', $later->id => '1.000']);
});

it('creates nothing when stock is short', function () {
    placeOrder(['items' => [['sku' => 'TEA-100', 'quantity' => 4], ['sku' => 'TEA-100', 'quantity' => 7]]])
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'insufficient');

    expect(SalesOrder::query()->count())->toBe(0)
        ->and(reservedOf($this->tea))->toBe('0.000');

    // The key was not used up: the shop can retry with a smaller order.
    placeOrder(['items' => [['sku' => 'TEA-100', 'quantity' => 4]]])->assertCreated();
});

it('replays a repeated request and refuses a reused key', function () {
    $body = ['external_ref' => 'WEB-1', 'items' => [['sku' => 'TEA-100', 'quantity' => 2]]];

    $first = placeOrder($body, 'key-a')->assertCreated();
    $again = placeOrder($body, 'key-a')->assertOk()->assertHeader('Idempotent-Replayed', 'true');

    expect($again->json('data'))->toEqual($first->json('data'))
        ->and(SalesOrder::query()->count())->toBe(1)
        ->and(reservedOf($this->tea))->toBe('2.000');

    placeOrder([...$body, 'items' => [['sku' => 'TEA-100', 'quantity' => 3]]], 'key-a')
        ->assertStatus(409)
        ->assertJsonPath('error.code', 'idempotency_key_reused');

    placeOrder($body, null)->assertStatus(400)->assertJsonPath('error.code', 'idempotency_key_missing');
});

it('answers business-rule refusals without reporting them as errors', function () {
    Exceptions::fake();

    placeOrder(['items' => [['sku' => 'TEA-100', 'quantity' => 50]]])->assertUnprocessable();
    placeOrder(['items' => [['sku' => 'TEA-100', 'quantity' => 1]]], 'key-b')->assertCreated();
    placeOrder(['items' => [['sku' => 'TEA-100', 'quantity' => 2]]], 'key-b')->assertStatus(409);

    Exceptions::assertNotReported(UserFacingException::class);
    Exceptions::assertNotReported(IdempotencyConflict::class);
});

it('reports unknown items, customers and warehouses as validation errors', function () {
    placeOrder(['customer_code' => 'NOPE', 'items' => [['sku' => 'TEA-100', 'quantity' => 1]]])
        ->assertUnprocessable()
        ->assertJsonStructure(['error' => ['fields' => ['customer_code']]]);

    placeOrder(['warehouse_id' => 999999, 'items' => [['sku' => 'TEA-100', 'quantity' => 1]]])
        ->assertJsonStructure(['error' => ['fields' => ['warehouse_id']]]);

    placeOrder(['items' => [['sku' => 'TEA-100', 'quantity' => 1], ['variant_id' => 999999, 'quantity' => 1]]])
        ->assertJsonStructure(['error' => ['fields' => ['items.1.variant_id']]]);

    placeOrder(['items' => []])->assertJsonStructure(['error' => ['fields' => ['items']]]);

    $this->tea->update(['is_active' => false]);
    placeOrder(['items' => [['sku' => 'TEA-100', 'quantity' => 1]]])->assertJsonPath('error.code', 'item_inactive');
});

it('keeps to the plan’s monthly order limit', function () {
    onPlan($this->company, 'business');
    config(['plans.plans.business.limits.monthly_orders' => 1]);

    placeOrder(['items' => [['sku' => 'TEA-100', 'quantity' => 1]]], 'k1')->assertCreated();
    placeOrder(['items' => [['sku' => 'TEA-100', 'quantity' => 1]]], 'k2')
        ->assertForbidden()
        ->assertJsonPath('error.code', 'limit_reached');
});

it('cancels an order and lets go of its stock', function () {
    $id = placeOrder(['items' => [['sku' => 'TEA-100', 'quantity' => 2]]])->json('data.id');

    api($this->token)->postJson("/api/v1/orders/{$id}/cancel")
        ->assertOk()
        ->assertJsonPath('data.status', 'cancelled');

    expect(reservedOf($this->tea))->toBe('0.000');

    api($this->token)->postJson("/api/v1/orders/{$id}/cancel")
        ->assertUnprocessable()
        ->assertJsonPath('error.code', 'cannot_cancel');
});

it('shows and lists only API orders', function () {
    $panelOrder = SalesOrder::query()->create(['warehouse_id' => $this->main->id, 'currency' => 'BDT', 'ordered_on' => today()]);
    $id = placeOrder(['external_ref' => 'WEB-7', 'items' => [['sku' => 'TEA-100', 'quantity' => 1]]])->json('data.id');

    api($this->token)->getJson("/api/v1/orders/{$id}")->assertOk()->assertJsonPath('data.items.0.sku', 'TEA-100');
    api($this->token)->getJson("/api/v1/orders/{$panelOrder->id}")->assertNotFound();

    api($this->token)->getJson('/api/v1/orders?filter[external_ref]=WEB-7&include=items')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $id)
        ->assertJsonPath('data.0.items.0.quantity', '1.000');

    api($this->token)->getJson('/api/v1/orders?filter[status]=cancelled')->assertJsonCount(0, 'data');
});

it('never records the company as a user while a token is signed in', function () {
    // After an API request, the authenticated "user" is the company.
    placeOrder(['items' => [['sku' => 'TEA-100', 'quantity' => 1]]])->assertCreated();
    expect(auth()->user())->toBeInstanceOf(Company::class);

    receiveStock($this->tea, $this->main, '1');

    expect(StockMovement::query()->latest('id')->first()->user_id)->toBeNull();
});

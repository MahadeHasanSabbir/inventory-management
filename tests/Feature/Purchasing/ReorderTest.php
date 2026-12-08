<?php

use App\Actions\Purchasing\CreateReorderPurchaseOrders;
use App\Actions\Purchasing\PlacePurchaseOrder;
use App\Actions\Purchasing\PurchasingException;
use App\Enums\CompanyRole;
use App\Enums\PurchaseOrderStatus;
use App\Enums\StockMovementType;
use App\Filament\App\Pages\Tenancy\EditCompanyProfile;
use App\Filament\App\Resources\ReorderSuggestions\Pages\ListReorderSuggestions;
use App\Jobs\ComputeVariantMetrics;
use App\Models\Company;
use App\Models\ExchangeRate;
use App\Models\ProductVariant;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\VariantMetric;
use App\Models\Warehouse;
use App\Services\Forecasting\ReorderSuggester;
use App\Services\Forecasting\VariantMetricsRefresher;
use App\Services\Forecasting\VelocityCalculator;
use App\Services\Inventory\StockService;
use Brick\Math\BigDecimal;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

beforeEach(function () {
    [$this->company, $this->manager] = companyWithMember(CompanyRole::Manager, [
        'base_currency' => 'BDT',
        'settings' => ['inventory' => ['review_period_days' => 7, 'default_lead_time_days' => 5]],
    ]);
    useCompany($this->company);
    $this->stock = app(StockService::class);
    $this->main = Warehouse::factory()->create(['name' => 'Main', 'is_default' => true]);
    $this->shop = Warehouse::factory()->create(['name' => 'Shop']);
    $this->local = Supplier::factory()->create(['name' => 'Karim Wholesale', 'currency' => 'BDT', 'lead_time_days' => 3]);
    $this->foreign = Supplier::factory()->create(['name' => 'Pearl River', 'currency' => 'USD', 'lead_time_days' => 21]);
    ExchangeRate::query()->create(['currency' => 'USD', 'rate' => '120', 'effective_on' => today()->subDay()->toDateString()]);
});

/**
 * Sell (or, with a negative quantity, take back) at a point in the past.
 */
function soldDaysAgo(ProductVariant $variant, Warehouse $warehouse, int $days, string $quantity): void
{
    test()->travelTo(now()->subDays($days));

    str_starts_with($quantity, '-')
        ? test()->stock->receive($variant, $warehouse, ltrim($quantity, '-'), StockMovementType::SaleReturn)
        : test()->stock->issue($variant, $warehouse, $quantity, StockMovementType::Sale);

    test()->travelBack();
}

function stockedDaysAgo(ProductVariant $variant, Warehouse $warehouse, int $days, string $quantity): void
{
    test()->travelTo(now()->subDays($days));
    receiveStock($variant, $warehouse, $quantity);
    test()->travelBack();
}

function metricOf(ProductVariant $variant, ?Warehouse $warehouse = null): VariantMetric
{
    return VariantMetric::query()
        ->where('product_variant_id', $variant->id)
        ->where('warehouse_id', ($warehouse ?? test()->main)->id)
        ->sole();
}

/**
 * @return array{product_variant_id: int, warehouse_id: int, quantity: string}
 */
function reorderLine(ProductVariant $variant, Warehouse $warehouse, string $quantity): array
{
    return ['product_variant_id' => $variant->id, 'warehouse_id' => $warehouse->id, 'quantity' => $quantity];
}

it('suggests enough to last the lead time and review period, net of stock and orders', function () {
    $suggest = fn (string $velocity, string $safety, string $reorderPoint, string $available, string $onOrder, bool $whole = true): string => (string) app(ReorderSuggester::class)->suggest(
        BigDecimal::of($velocity), 5, 7, BigDecimal::of($safety), BigDecimal::of($reorderPoint), BigDecimal::of($available), BigDecimal::of($onOrder), $whole,
    );

    expect($suggest('2', '3', '0', '10', '4'))->toBe('13.000')      // 2 × 12 + 3 − 10 − 4
        ->and($suggest('0.35', '0', '0', '0', '0'))->toBe('5.000')   // 4.2, rounded up to whole units
        ->and($suggest('0.35', '0', '0', '0', '0', false))->toBe('4.200')
        ->and($suggest('0', '0', '10', '4', '0'))->toBe('6.000')     // nothing sells, but below the reorder point
        ->and($suggest('1', '0', '0', '30', '0'))->toBe('0.000')     // stocked well enough
        ->and((string) app(ReorderSuggester::class)->daysOfCover(BigDecimal::of('10'), BigDecimal::of('4')))->toBe('2.5')
        ->and(app(ReorderSuggester::class)->daysOfCover(BigDecimal::of('10'), BigDecimal::zero()))->toBeNull();
});

it('measures net sales per day at each warehouse, averaging new items over the days stocked', function () {
    $rice = stockItem();
    stockedDaysAgo($rice, $this->main, 120, '100');
    stockedDaysAgo($rice, $this->shop, 120, '100');
    soldDaysAgo($rice, $this->main, 60, '30');
    soldDaysAgo($rice, $this->shop, 10, '12');
    soldDaysAgo($rice, $this->shop, 5, '-2');     // a customer return
    soldDaysAgo($rice, $this->main, 100, '50');   // outside both windows
    // Moving stock between warehouses is not demand.
    $this->stock->issue($rice, $this->main, '5', StockMovementType::TransferOut);
    $this->stock->receive($rice, $this->shop, '5', StockMovementType::TransferIn);

    $tea = stockItem();
    stockedDaysAgo($tea, $this->main, 10, '50');
    soldDaysAgo($tea, $this->main, 5, '10');

    $velocity = app(VelocityCalculator::class)->forVariants([$rice->id, $tea->id], now());
    $at = fn (ProductVariant $variant, Warehouse $warehouse): array => array_map('strval', $velocity[$variant->id][$warehouse->id]);

    expect($at($rice, $this->main))->toBe(['velocity_30d' => '0.0000', 'velocity_90d' => '0.3333', 'velocity' => '0.1667']) // 30 / 90
        ->and($at($rice, $this->shop))->toBe(['velocity_30d' => '0.3333', 'velocity_90d' => '0.1111', 'velocity' => '0.2222']) // 10 net
        ->and($at($tea, $this->main))->toBe(['velocity_30d' => '1.0000', 'velocity_90d' => '1.0000', 'velocity' => '1.0000']) // 10 over the 10 days stocked
        ->and($velocity[$tea->id])->not->toHaveKey($this->shop->id);
});

it('works out each item\'s position, cover and suggestion at each warehouse', function () {
    $rice = stockItem(variant: ['reorder_point' => '0', 'safety_stock' => '5', 'preferred_supplier_id' => $this->local->id]);
    stockedDaysAgo($rice, $this->main, 30, '40');
    soldDaysAgo($rice, $this->main, 20, '30'); // 1 a day: stocked for 30 days, so over both windows
    receiveStock($rice, $this->shop, '3');        // nothing sold at the shop yet

    $draft = PurchaseOrder::query()->create(['supplier_id' => $this->local->id, 'warehouse_id' => $this->main->id, 'currency' => 'BDT', 'ordered_on' => today()->toDateString()]);
    $draft->items()->create(['product_variant_id' => $rice->id, 'quantity' => '2', 'unit_cost' => '50']);
    $cancelled = PurchaseOrder::query()->create(['supplier_id' => $this->local->id, 'warehouse_id' => $this->main->id, 'currency' => 'BDT', 'ordered_on' => today()->toDateString()]);
    $cancelled->items()->create(['product_variant_id' => $rice->id, 'quantity' => '100', 'unit_cost' => '50']);
    $cancelled->forceFill(['status' => PurchaseOrderStatus::Cancelled])->save();

    $own = stockItem(variant: ['lead_time_days' => 1, 'preferred_supplier_id' => $this->foreign->id]);
    $unsupplied = stockItem();
    $unstocked = stockItem(variant: ['reorder_point' => '3']);
    $unstocked->product->update(['track_stock' => false]);

    // Rice at both warehouses; the others, never stocked, at the default one.
    expect(app(VariantMetricsRefresher::class)->refresh())->toBe(4);

    $metric = metricOf($rice);

    expect($metric->velocity)->toBe('1.0000')
        ->and($metric->available)->toBe('10.000')
        ->and($metric->on_order)->toBe('2.000')         // the draft, not the cancelled order
        ->and($metric->days_of_cover)->toBe('10.0')
        ->and($metric->lead_time_days)->toBe(3)          // the supplier's
        ->and($metric->suggested_reorder_qty)->toBe('3.000') // 1 × (3 + 7) + 5 − 10 − 2
        ->and(metricOf($rice, $this->shop)->only(['velocity', 'available', 'on_order', 'suggested_reorder_qty']))
        ->toBe(['velocity' => '0.0000', 'available' => '3.000', 'on_order' => '0.000', 'suggested_reorder_qty' => '2.000']) // safety stock 5 − 3
        ->and(metricOf($own)->lead_time_days)->toBe(1)   // the item's own
        ->and(metricOf($unsupplied)->lead_time_days)->toBe(5) // the company default
        ->and(metricOf($unsupplied)->days_of_cover)->toBeNull()
        ->and(VariantMetric::query()->where('product_variant_id', $unstocked->id)->exists())->toBeFalse();

    // Items taken off sale, and closed warehouses, drop out.
    $own->update(['is_active' => false]);
    $this->shop->update(['is_active' => false]);
    app(VariantMetricsRefresher::class)->refresh();

    expect(VariantMetric::query()->where('product_variant_id', $own->id)->exists())->toBeFalse()
        ->and(VariantMetric::query()->where('warehouse_id', $this->shop->id)->exists())->toBeFalse()
        ->and(VariantMetric::query()->count())->toBe(2);
});

it('turns suggestions into one draft order per supplier and warehouse, at the last price paid or the list cost', function () {
    $rice = stockItem(variant: ['sku' => 'RICE', 'cost' => '80', 'preferred_supplier_id' => $this->local->id]);
    $tea = stockItem(variant: ['sku' => 'TEA', 'cost' => '240', 'preferred_supplier_id' => $this->foreign->id]);
    $salt = stockItem(variant: ['sku' => 'SALT', 'cost' => '20']);

    // Rice was last bought from Karim at 75.
    $previous = PurchaseOrder::query()->create(['supplier_id' => $this->local->id, 'warehouse_id' => $this->main->id, 'currency' => 'BDT', 'ordered_on' => today()->toDateString()]);
    $previous->items()->create(['product_variant_id' => $rice->id, 'quantity' => '1', 'unit_cost' => '75']);
    app(PlacePurchaseOrder::class)($previous, $this->manager);

    $orders = app(CreateReorderPurchaseOrders::class)([
        reorderLine($rice, $this->shop, '12'),
        reorderLine($rice, $this->main, '4'),
        reorderLine($tea, $this->shop, '5'),
        reorderLine($salt, $this->shop, '0'),
    ], $this->manager);

    expect($orders)->toHaveCount(3)
        ->and($orders[0]->warehouse_id)->toBe($this->main->id)
        ->and($orders[0]->items()->sole()->quantity)->toBe('4.000')
        ->and($orders[1]->supplier_id)->toBe($this->local->id)
        ->and($orders[1]->status)->toBe(PurchaseOrderStatus::Draft)
        ->and($orders[1]->warehouse_id)->toBe($this->shop->id)
        ->and($orders[1]->expected_on->toDateString())->toBe($this->company->today()->addDays(3)->toDateString())
        ->and($orders[1]->created_by)->toBe($this->manager->id)
        ->and($orders[1]->items()->sole()->only(['quantity', 'unit_cost']))->toBe(['quantity' => '12.000', 'unit_cost' => '75.000000'])
        ->and($orders[1]->total->getAmount()->compareTo('900'))->toBe(0)
        ->and($orders[2]->currency)->toBe('USD')
        ->and($orders[2]->exchange_rate)->toBe('120.0000000000')
        ->and($orders[2]->items()->sole()->unit_cost)->toBe('2.000000'); // 240 BDT at 120

    // The new drafts count as on order straight away (at main, with the 1 still to come on the earlier order).
    expect(metricOf($rice, $this->shop)->on_order)->toBe('12.000')
        ->and(metricOf($rice)->on_order)->toBe('5.000');
});

it('needs a supplier for every item, and an exchange rate for foreign ones', function () {
    $salt = stockItem(variant: ['sku' => 'SALT']);
    $inactive = Supplier::factory()->create(['name' => 'Gone', 'currency' => 'BDT', 'is_active' => false]);
    $tea = stockItem(variant: ['sku' => 'TEA', 'preferred_supplier_id' => $inactive->id]);

    $lines = [reorderLine($salt, $this->main, '1'), reorderLine($tea, $this->main, '1')];

    expect(fn () => app(CreateReorderPurchaseOrders::class)($lines, $this->manager))
        ->toThrow(PurchasingException::class, __('purchasing.errors.no_supplier', ['items' => 'SALT, TEA']));

    $orders = app(CreateReorderPurchaseOrders::class)($lines, $this->manager, fallback: $this->local);
    expect($orders)->toHaveCount(1)->and($orders[0]->items()->count())->toBe(2);

    $euro = Supplier::factory()->create(['name' => 'Lyon', 'currency' => 'EUR']);
    expect(fn () => app(CreateReorderPurchaseOrders::class)([reorderLine($salt, $this->main, '1')], $this->manager, fallback: $euro))
        ->toThrow(PurchasingException::class, __('purchasing.errors.missing_rate', ['currency' => 'EUR', 'supplier' => 'Lyon']))
        ->and(fn () => app(CreateReorderPurchaseOrders::class)([reorderLine($salt, $this->main, '0')], $this->manager))
        ->toThrow(PurchasingException::class, __('purchasing.errors.nothing_to_reorder'));

    $this->shop->update(['is_active' => false]);
    expect(fn () => app(CreateReorderPurchaseOrders::class)([reorderLine($salt, $this->shop, '1')], $this->manager, fallback: $this->local))
        ->toThrow(PurchasingException::class, __('purchasing.errors.warehouse_inactive', ['warehouse' => 'Shop']));
});

it('lists suggestions and makes draft orders from the selected ones', function () {
    $this->actingAs($this->manager);
    inAppPanel($this->company);

    $rice = stockItem(variant: ['reorder_point' => '10', 'preferred_supplier_id' => $this->local->id]);
    $stocked = stockItem(variant: ['preferred_supplier_id' => $this->local->id]);
    receiveStock($stocked, $this->main, '50');
    app(VariantMetricsRefresher::class)->refresh();

    $suggestion = metricOf($rice);

    Livewire::test(ListReorderSuggestions::class)
        ->assertCanSeeTableRecords([$suggestion])
        ->assertCanNotSeeTableRecords([metricOf($stocked)])
        ->selectTableRecords([$suggestion->id])
        ->callAction(TestAction::make('createOrders')->table()->bulk())
        ->assertHasNoFormErrors()
        ->assertRedirect();

    $order = PurchaseOrder::query()->sole();

    expect($order->warehouse_id)->toBe($this->main->id)
        ->and($order->items()->sole()->quantity)->toBe('10.000')
        ->and(metricOf($rice)->suggested_reorder_qty)->toBe('0.000');

    Queue::fake();

    Livewire::test(ListReorderSuggestions::class)
        ->callAction('recalculate')
        ->assertNotified(__('purchasing.reorder.notifications.recalculating'));

    Queue::assertPushed(ComputeVariantMetrics::class, fn (ComputeVariantMetrics $job): bool => $job->companyId === $this->company->id);
});

it('lets viewers see suggestions but not order, and keeps cashiers out', function () {
    $viewer = memberWith($this->company, CompanyRole::Viewer);
    $cashier = memberWith($this->company, CompanyRole::Cashier);
    $this->actingAs($viewer);
    inAppPanel($this->company);

    Livewire::test(ListReorderSuggestions::class)
        ->assertActionHidden('recalculate')
        ->assertActionHidden(TestAction::make('createOrders')->table()->bulk());

    $this->actingAs($cashier);
    Livewire::test(ListReorderSuggestions::class)->assertForbidden();
});

it('queues a nightly forecast for every active company', function () {
    Queue::fake();
    $suspended = Company::factory()->create(['suspended_at' => now()]);

    $this->artisan('inventory:compute-metrics')->assertSuccessful();

    Queue::assertPushed(ComputeVariantMetrics::class, fn (ComputeVariantMetrics $job): bool => $job->companyId === $this->company->id);
    Queue::assertNotPushed(ComputeVariantMetrics::class, fn (ComputeVariantMetrics $job): bool => $job->companyId === $suspended->id);
});

it('runs the forecast as the company it was queued for', function () {
    $item = stockItem(variant: ['reorder_point' => '4']);
    useCompany(null);

    ComputeVariantMetrics::dispatchSync($this->company->id);

    useCompany($this->company);
    expect(metricOf($item)->suggested_reorder_qty)->toBe('4.000');
});

it('saves the reorder settings on the company profile', function () {
    [$company, $owner] = companyWithMember(CompanyRole::Owner);
    $this->actingAs($owner);
    inAppPanel($company);

    Livewire::test(EditCompanyProfile::class)
        ->assertSchemaStateSet(['settings.inventory.review_period_days' => 7, 'settings.inventory.default_lead_time_days' => 7])
        ->fillForm(['settings.inventory.review_period_days' => 14, 'settings.inventory.default_lead_time_days' => 10])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($company->fresh()->reorderReviewDays())->toBe(14)
        ->and($company->fresh()->defaultLeadTimeDays())->toBe(10);
});

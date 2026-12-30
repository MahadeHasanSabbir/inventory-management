<?php

use App\Actions\Sales\ConfirmSalesOrder;
use App\Actions\Sales\FulfilSalesOrder;
use App\Actions\Sales\ReturnSalesOrder;
use App\Enums\CompanyRole;
use App\Enums\SalesOrderStatus;
use App\Enums\StockMovementType;
use App\Enums\TrackingMode;
use App\Filament\App\Pages\Reports\ExpiryReportPage;
use App\Filament\App\Pages\Reports\SalesReportPage;
use App\Filament\App\Pages\Reports\StockValuationPage;
use App\Filament\App\Resources\StockMovements\Pages\ListStockMovements;
use App\Filament\App\Widgets\InventoryOverview;
use App\Filament\App\Widgets\LowStockItems;
use App\Filament\App\Widgets\SalesOverview;
use App\Filament\App\Widgets\SalesTrendChart;
use App\Filament\App\Widgets\TopItems;
use App\Models\Batch;
use App\Models\Customer;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\SalesOrder;
use App\Models\Warehouse;
use App\Services\Inventory\StockService;
use App\Services\Reports\ExpiryReport;
use App\Services\Reports\ReportPeriod;
use App\Services\Reports\SalesReport;
use App\Services\Reports\StockValuationReport;
use App\Support\Money\MoneyFormatter;
use App\Support\Reports\SpreadsheetExport;
use Brick\Math\BigDecimal;
use Brick\Money\Money;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo('2026-06-15 10:00:00');
    [$this->company, $this->manager] = companyWithMember(CompanyRole::Manager, ['base_currency' => 'BDT']);
    useCompany($this->company);
    $this->actingAs($this->manager);
    $this->main = Warehouse::factory()->create(['name' => 'Main', 'is_default' => true]);
    $this->shop = Warehouse::factory()->create(['name' => 'Shop']);
    $this->rahim = Customer::factory()->create(['name' => 'Rahim Store']);
    // Bought at 60 a unit: average cost 60.
    $this->soap = stockItem(variant: ['sku' => 'SOAP-1']);
    $this->rice = stockItem(variant: ['sku' => 'RICE-5']);
    receiveStock($this->soap, $this->main, '50');
    receiveStock($this->rice, $this->main, '20');
    receiveStock($this->rice, $this->shop, '5');
});

/**
 * An amount as the screens show it.
 */
function bdt(string $amount): string
{
    return MoneyFormatter::format(Money::of($amount, 'BDT'));
}

/**
 * A sales order that has shipped (unless another status is asked for).
 *
 * @param  list<array{0: ProductVariant, 1: string, 2: string, 3?: string, 4?: string}>  $lines  [variant, quantity, unit price, discount %, tax %]
 * @param  array<string, mixed>  $attributes
 */
function shippedOrder(array $lines, array $attributes = [], bool $ship = true): SalesOrder
{
    $order = SalesOrder::query()->create([
        'customer_id' => test()->rahim->id,
        'warehouse_id' => test()->main->id,
        'currency' => 'BDT',
        'ordered_on' => today()->toDateString(),
        ...$attributes,
    ]);

    foreach ($lines as $line) {
        $order->items()->create([
            'product_variant_id' => $line[0]->id,
            'quantity' => $line[1],
            'unit_price' => $line[2],
            'discount_rate' => $line[3] ?? '0',
            'tax_rate' => $line[4] ?? '0',
        ]);
    }

    $order->recalculateTotals();

    if ($ship) {
        app(ConfirmSalesOrder::class)($order, test()->manager);
        app(FulfilSalesOrder::class)($order, test()->manager);
    }

    return $order->fresh();
}

/**
 * Soap: 10 at 100 less 10% (+15% tax, not revenue), 2 back into stock, 1 written off.
 * Rice: 1 at USD 5 to a walk-in customer at 120 BDT a dollar.
 * Revenue 7 × 90 + 600 = 1230 · cost (10 − 2) × 60 + 60 = 540.
 */
function sellTheUsualMix(): void
{
    $soapOrder = shippedOrder([[test()->soap, '10', '100', '10', '15']], ['ordered_on' => '2026-06-13']);
    $line = $soapOrder->items->sole();
    app(ReturnSalesOrder::class)($soapOrder, test()->manager, [], [['sales_order_item_id' => $line->id, 'quantity' => '2', 'restock' => true]]);
    app(ReturnSalesOrder::class)($soapOrder, test()->manager, [], [['sales_order_item_id' => $line->id, 'quantity' => '1', 'restock' => false]]);

    shippedOrder([[test()->rice, '1', '5']], ['customer_id' => null, 'currency' => 'USD', 'exchange_rate' => '120', 'ordered_on' => '2026-06-14']);

    // Not sales: a draft, a cancelled order and one before the period.
    shippedOrder([[test()->soap, '5', '100']], ship: false);
    shippedOrder([[test()->soap, '5', '100']], ship: false)->forceFill(['status' => SalesOrderStatus::Cancelled])->save();
    shippedOrder([[test()->soap, '1', '100']], ['ordered_on' => '2026-04-01']);
}

it('reports sales before tax and net of returns, in the base currency, with cost and profit', function () {
    sellTheUsualMix();
    $period = ReportPeriod::lastDays('2026-06-15', 30);

    expect(app(SalesReport::class)->totals($period))->toMatchArray([
        'orders' => 2,
        'quantity' => '8.000',
        'revenue' => '1230.00',
        // The written-off soap is still a cost: it was lost.
        'cost' => '540.00',
        'profit' => '690.00',
        'margin' => '56.1',
    ]);

    $items = app(SalesReport::class)->rows($period, 'item');
    expect($items->pluck('label')->all())->toBe([$this->soap->displayName(), $this->rice->displayName()])
        ->and($items[0])->toMatchArray(['detail' => 'SOAP-1', 'revenue' => '630.00', 'cost' => '480.00', 'profit' => '150.00'])
        ->and($items[1])->toMatchArray(['detail' => 'RICE-5', 'revenue' => '600.00', 'cost' => '60.00']);

    expect(app(SalesReport::class)->rows($period, 'day')->pluck('revenue', 'label')->all())
        ->toBe(['13 Jun 2026' => '630.00', '14 Jun 2026' => '600.00'])
        ->and(app(SalesReport::class)->rows($period, 'month')->pluck('label')->all())->toBe(['June 2026'])
        ->and(app(SalesReport::class)->rows($period, 'week')->pluck('label')->all())->toBe(['Week of 8 Jun 2026'])
        ->and(app(SalesReport::class)->rows($period, 'customer')->pluck('label')->all())->toBe(['Rahim Store', 'Walk-in customers'])
        ->and(app(SalesReport::class)->rows($period, 'category')->pluck('label')->all())->toBe(['No category'])
        ->and(app(SalesReport::class)->rows($period, 'warehouse')->pluck('label')->all())->toBe(['Main']);

    // Filters narrow the rows.
    expect(app(SalesReport::class)->totals($period, ['warehouse_id' => $this->shop->id])['orders'])->toBe(0)
        ->and(app(SalesReport::class)->totals($period, ['channel' => 'pos'])['revenue'])->toBe('0.00')
        ->and(app(SalesReport::class)->rows($period, 'channel')->sole()['label'])->toBe(__('sales.channels.manual'));
});

it('only reports the current company’s sales', function () {
    sellTheUsualMix();
    [$other, $otherOwner] = companyWithMember(CompanyRole::Owner, ['base_currency' => 'BDT']);

    useCompany($other);
    $warehouse = Warehouse::factory()->create();
    $item = stockItem();
    $order = SalesOrder::query()->create(['warehouse_id' => $warehouse->id, 'currency' => 'BDT', 'ordered_on' => '2026-06-14']);
    $order->items()->create(['product_variant_id' => $item->id, 'quantity' => '1000', 'unit_price' => '1000']);
    // Shipped, as far as the report can tell.
    DB::table('sales_orders')->where('id', $order->id)->update(['status' => 'fulfilled']);

    expect(app(SalesReport::class)->totals(ReportPeriod::lastDays('2026-06-15', 30))['revenue'])->toBe('1000000.00');

    useCompany($this->company);
    expect(app(SalesReport::class)->totals(ReportPeriod::lastDays('2026-06-15', 30))['revenue'])->toBe('1230.00');
});

it('works out report periods', function () {
    $period = ReportPeriod::lastDays('2026-03-31', 30);

    expect($period->from->toDateString())->toBe('2026-03-02')
        ->and($period->days())->toBe(30)
        ->and($period->previous()->from->toDateString())->toBe('2026-01-31')
        ->and($period->previous()->to->toDateString())->toBe('2026-03-01')
        ->and($period->yearEarlier()->to->toDateString())->toBe('2025-03-31')
        ->and((new ReportPeriod('2024-02-29', '2024-03-01'))->yearEarlier()->from->toDateString())->toBe('2023-02-28')
        ->and((new ReportPeriod('2026-06-01', '2026-06-03'))->dates())->toBe(['2026-06-01', '2026-06-02', '2026-06-03']);

    expect(fn () => new ReportPeriod('2026-06-02', '2026-06-01'))->toThrow(InvalidArgumentException::class);
});

it('values stock on hand at average cost, by item, warehouse or category', function () {
    // Bought again dearer: average (20 × 60 + 5 × 60 + 25 × 84) / 50 = 72.
    receiveStock($this->rice, $this->main, '25', cost: '84');
    // Untracked items hold no stock value.
    ProductVariant::factory()->for(Product::factory()->state(['track_stock' => false]))->create();

    $report = app(StockValuationReport::class);

    expect($report->total())->toEqual(BigDecimal::of('6600.00'))
        ->and($report->rows('item')->map(fn (array $row): array => [$row['detail'], $row['quantity'], $row['avg_cost'], $row['value']])->all())->toBe([
            ['RICE-5', '50.000', '72.000000', '3600.00'],
            ['SOAP-1', '50.000', '60.000000', '3000.00'],
        ])
        ->and($report->rows('warehouse')->pluck('value', 'label')->all())->toBe(['Main' => '6240.00', 'Shop' => '360.00'])
        ->and($report->rows('item', ['warehouse_id' => $this->shop->id])->sole()['value'])->toBe('360.00')
        ->and($report->rows('category')->sole()['label'])->toBe('No category');
});

it('lists lots in stock about to expire, soonest first', function () {
    $milk = stockItem(TrackingMode::Batch, ['sku' => 'MILK-1']);
    $expired = Batch::factory()->for($milk, 'variant')->expiresOn('2026-06-12')->create(['lot_number' => 'OLD']);
    $soon = Batch::factory()->for($milk, 'variant')->expiresOn('2026-06-25')->create(['lot_number' => 'SOON']);
    $later = Batch::factory()->for($milk, 'variant')->expiresOn('2026-09-01')->create(['lot_number' => 'LATER']);
    $sold = Batch::factory()->for($milk, 'variant')->expiresOn('2026-06-20')->create(['lot_number' => 'GONE']);
    receiveStock($milk, $this->main, '4', $expired);
    receiveStock($milk, $this->shop, '6', $soon);
    receiveStock($milk, $this->main, '8', $later);
    receiveStock($milk, $this->main, '1', $sold);
    app(StockService::class)->issue($milk, $this->main, '1', StockMovementType::Sale, batch: $sold);

    $rows = app(ExpiryReport::class)->rows(30);

    expect($rows->map(fn (array $row): array => [$row['lot'], $row['warehouse'], $row['days_left'], $row['quantity'], $row['value']])->all())->toBe([
        ['OLD', 'Main', -3, '4.000', '240.00'],
        ['SOON', 'Shop', 10, '6.000', '360.00'],
    ])
        ->and(app(ExpiryReport::class)->rows(30, ['include_expired' => false])->pluck('lot')->all())->toBe(['SOON'])
        ->and(app(ExpiryReport::class)->rows(30, ['warehouse_id' => $this->main->id])->pluck('lot')->all())->toBe(['OLD'])
        ->and(app(ExpiryReport::class)->count(30))->toBe(2)
        ->and(app(ExpiryReport::class)->count(90))->toBe(3);
});

it('exports rows to CSV and Excel', function () {
    $columns = ['name' => 'Name', 'sku' => 'SKU', 'amount' => 'Amount'];
    $rows = [['name' => 'চাল', 'sku' => '00123', 'amount' => '1250.50'], ['name' => 'Soap', 'sku' => 'S-1', 'amount' => null]];

    $csv = SpreadsheetExport::download('test', 'csv', $columns, $rows, ['amount']);
    ob_start();
    $csv->sendContent();
    $content = ob_get_clean();

    expect($csv->headers->get('Content-Disposition'))->toContain('test-2026-06-15.csv')
        ->and($content)->toBe("\u{FEFF}Name,SKU,Amount\nচাল,00123,1250.5\nSoap,S-1,\n");

    $xlsx = SpreadsheetExport::download('test', 'xlsx', $columns, $rows, ['amount']);
    ob_start();
    $xlsx->sendContent();

    expect(substr((string) ob_get_clean(), 0, 2))->toBe('PK')
        ->and($xlsx->headers->get('Content-Disposition'))->toContain('test-2026-06-15.xlsx');
});

it('shows the sales report and exports it as filtered', function () {
    sellTheUsualMix();
    inAppPanel($this->company);

    Livewire::test(SalesReportPage::class)
        ->assertOk()
        ->assertSee('13 Jun 2026')
        ->assertSee(bdt('1230.00'))
        ->filterTable('group', 'item')
        ->assertSee($this->soap->displayName())
        ->assertSee('SOAP-1')
        ->filterTable('period', ['from' => '2026-06-14', 'until' => '2026-06-15'])
        ->assertDontSee('SOAP-1')
        ->callAction(TestAction::make('export')->table(), ['format' => 'csv'])
        ->assertFileDownloaded('sales-report-2026-06-15.csv');

    // Soap: 50 − 10 sold + 2 restocked − 1 in April, at 60.
    Livewire::test(StockValuationPage::class)
        ->assertOk()
        ->assertSee(bdt('2460.00'))
        ->filterTable('group', 'warehouse')
        ->assertSee('Shop')
        ->callAction(TestAction::make('export')->table(), ['format' => 'xlsx'])
        ->assertFileDownloaded('stock-value-2026-06-15.xlsx');
});

it('exports the stock history as filtered', function () {
    inAppPanel($this->company);

    Livewire::test(ListStockMovements::class)
        ->filterTable('warehouse_id', $this->shop->id)
        ->callAction('export', ['format' => 'csv'])
        ->assertFileDownloaded('stock-history-2026-06-15.csv');
});

it('keeps purchase costs in the stock history from cashiers', function (CompanyRole $role, bool $sees) {
    $this->actingAs(memberWith($this->company, $role));
    inAppPanel($this->company);

    $page = Livewire::test(ListStockMovements::class)->assertOk();
    $sees ? $page->assertTableColumnVisible('unit_cost') : $page->assertTableColumnHidden('unit_cost');

    $page->callAction('export', ['format' => 'csv']);
    $csv = base64_decode($page->effects['download']['content']);
    expect(str_contains($csv, __('inventory.fields.unit_cost')))->toBe($sees);
})->with([
    'cashier' => [CompanyRole::Cashier, false],
    'staff' => [CompanyRole::Staff, true],
    'viewer' => [CompanyRole::Viewer, true],
    'manager' => [CompanyRole::Manager, true],
]);

it('keeps money figures to those who may see reports', function () {
    $staff = memberWith($this->company, CompanyRole::Staff);
    $this->actingAs($staff);
    inAppPanel($this->company);

    $this->get(SalesReportPage::getUrl())->assertForbidden();
    $this->get(StockValuationPage::getUrl())->assertForbidden();
    $this->get(ExpiryReportPage::getUrl())->assertOk();
    // Stock people see what is expiring, but not what it is worth.
    Livewire::test(ExpiryReportPage::class)->assertOk()->assertTableColumnHidden('value');

    expect(SalesOverview::canView())->toBeFalse()
        ->and(SalesTrendChart::canView())->toBeFalse()
        ->and(TopItems::canView())->toBeFalse()
        ->and(InventoryOverview::canView())->toBeTrue()
        ->and(LowStockItems::canView())->toBeTrue();

    Livewire::test(InventoryOverview::class)
        ->assertDontSee(__('reports.dashboard.stock_value'))
        ->assertSee(__('reports.dashboard.low_stock'));

    // A viewer can look at everything but money.
    $this->actingAs(memberWith($this->company, CompanyRole::Viewer));
    $this->get(SalesReportPage::getUrl())->assertForbidden();
    expect(InventoryOverview::canView())->toBeTrue()
        ->and(SalesOverview::canView())->toBeFalse();

    $this->actingAs($this->manager);
    $this->get(SalesReportPage::getUrl())->assertOk();
    $this->get(StockValuationPage::getUrl())->assertOk();
});

it('fills the dashboard', function () {
    sellTheUsualMix();
    $this->rice->update(['reorder_point' => '30']);
    inAppPanel($this->company);

    $this->get("/app/{$this->company->slug}")->assertOk();

    Livewire::test(SalesOverview::class)
        ->assertSee(__('reports.dashboard.last_30_days'))
        ->assertSee(bdt('1230.00'))
        ->assertSee(bdt('690.00'))
        ->assertSee('56.1% margin');
    Livewire::test(InventoryOverview::class)
        ->assertSee(__('reports.dashboard.stock_value'))
        ->assertSee(__('reports.dashboard.reorder'));
    Livewire::test(SalesTrendChart::class)->assertOk();
    Livewire::test(TopItems::class)->assertSee($this->soap->displayName())->assertSee(bdt('630.00'));
    Livewire::test(LowStockItems::class)->assertSee('RICE-5')->assertDontSee('SOAP-1');
});

it('exports text that looks like a formula as text', function () {
    $rows = array_map(fn (string $name): array => ['name' => $name], ['=1+1', '+1+1', '-1+1', '@SUM(1)', '-5.000', '+8801712345678']);
    $export = function (string $format) use ($rows): string {
        ob_start();
        SpreadsheetExport::download('test', $format, ['name' => 'Name'], $rows)->sendContent();

        return (string) ob_get_clean();
    };

    // Plain numbers and phone numbers are left as they are.
    expect($export('csv'))->toBe("\u{FEFF}Name\n'=1+1\n'+1+1\n'-1+1\n'@SUM(1)\n-5.000\n+8801712345678\n");

    $file = tempnam(sys_get_temp_dir(), 'xlsx');
    file_put_contents($file, $export('xlsx'));
    $zip = new ZipArchive;
    $zip->open($file);
    $sheet = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
    $zip->close();
    unlink($file);

    expect($sheet)->toContain('<t>=1+1</t>')->not->toContain('<f>');
});

<?php

use App\Enums\AdjustmentReason;
use App\Enums\CompanyRole;
use App\Enums\DocumentStatus;
use App\Enums\StockMovementType;
use App\Enums\TransferStatus;
use App\Filament\App\Resources\StockAdjustments\Pages\CreateStockAdjustment;
use App\Filament\App\Resources\StockAdjustments\Pages\ViewStockAdjustment;
use App\Filament\App\Resources\StockCounts\Pages\CountStock;
use App\Filament\App\Resources\StockCounts\Pages\CreateStockCount;
use App\Filament\App\Resources\StockLevels\Pages\ListStockLevels;
use App\Filament\App\Resources\StockTransfers\Pages\ViewStockTransfer;
use App\Filament\App\Resources\Warehouses\Pages\ManageWarehouses;
use App\Models\Company;
use App\Models\ProductVariant;
use App\Models\StockAdjustment;
use App\Models\StockCount;
use App\Models\StockLevel;
use App\Models\StockTransfer;
use App\Models\Warehouse;
use App\Services\Inventory\StockException;
use App\Services\Inventory\StockService;
use Filament\Actions\DeleteAction;
use Filament\Actions\Testing\TestAction;
use Filament\Forms\Components\Repeater;
use Livewire\Livewire;

beforeEach(function () {
    [$this->company, $this->manager] = companyWithMember(CompanyRole::Manager, ['base_currency' => 'BDT']);
    $this->actingAs($this->manager);
    inAppPanel($this->company);
    $this->main = Warehouse::factory()->create(['name' => 'Main']);
    $this->shop = Warehouse::factory()->create(['name' => 'Shop']);
    $this->item = ProductVariant::factory()->create(['sku' => 'TEA-1', 'barcode' => '2000000000022']);
});

it('creates and posts an adjustment', function () {
    $undoRepeaterFake = Repeater::fake();

    Livewire::test(CreateStockAdjustment::class)
        ->fillForm([
            'warehouse_id' => $this->main->id,
            'reason' => AdjustmentReason::Opening,
            'lines' => [['product_variant_id' => $this->item->id, 'quantity' => '25', 'unit_cost' => '80']],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $undoRepeaterFake();

    $adjustment = StockAdjustment::query()->sole();

    Livewire::test(ViewStockAdjustment::class, ['record' => $adjustment->getRouteKey()])
        ->callAction('post')
        ->assertNotified(__('inventory.notifications.posted'));

    expect($adjustment->fresh()->status)->toBe(DocumentStatus::Posted)
        ->and(levelOf($this->item, $this->main))->toBe('25.000')
        ->and($this->item->fresh()->avg_cost)->toBe('80.000000');
});

it('rejects a zero change on an adjustment line', function () {
    $undoRepeaterFake = Repeater::fake();

    Livewire::test(CreateStockAdjustment::class)
        ->fillForm([
            'warehouse_id' => $this->main->id,
            'reason' => AdjustmentReason::Correction,
            'lines' => [['product_variant_id' => $this->item->id, 'quantity' => '0']],
        ])
        ->call('create')
        ->assertHasFormErrors(['lines.0.quantity']);

    $undoRepeaterFake();
});

it('shows a stock problem to the user and keeps the draft', function () {
    $adjustment = StockAdjustment::query()->create(['warehouse_id' => $this->main->id, 'reason' => AdjustmentReason::Damaged]);
    $adjustment->lines()->create(['product_variant_id' => $this->item->id, 'quantity' => '-3']);

    Livewire::test(ViewStockAdjustment::class, ['record' => $adjustment->getRouteKey()])
        ->callAction('post')
        ->assertNotified();

    expect($adjustment->fresh()->status)->toBe(DocumentStatus::Draft);
});

it('lets staff prepare adjustments but only managers post them', function () {
    $staff = memberWith($this->company, CompanyRole::Staff);
    $adjustment = StockAdjustment::query()->create(['warehouse_id' => $this->main->id, 'reason' => AdjustmentReason::Found]);
    $adjustment->lines()->create(['product_variant_id' => $this->item->id, 'quantity' => '1']);

    $this->actingAs($staff);

    $this->get("/app/{$this->company->slug}/stock-adjustments/create")->assertOk();
    Livewire::test(ViewStockAdjustment::class, ['record' => $adjustment->getRouteKey()])->assertActionHidden('post');

    $this->actingAs($this->manager);
    Livewire::test(ViewStockAdjustment::class, ['record' => $adjustment->getRouteKey()])->assertActionVisible('post');
});

it('lets cashiers see stock but not change it', function () {
    $cashier = memberWith($this->company, CompanyRole::Cashier);
    $this->actingAs($cashier);

    $this->get("/app/{$this->company->slug}/stock")->assertOk();
    $this->get("/app/{$this->company->slug}/stock-adjustments/create")->assertForbidden();
    $this->get("/app/{$this->company->slug}/stock-transfers/create")->assertForbidden();
    $this->get("/app/{$this->company->slug}/stock-counts/create")->assertForbidden();
    $this->get("/app/{$this->company->slug}/warehouses")->assertForbidden();
});

it('dispatches and receives a transfer from its page', function () {
    app(StockService::class)->receive($this->item, $this->main, 10, StockMovementType::Purchase);
    $transfer = StockTransfer::query()->create(['from_warehouse_id' => $this->main->id, 'to_warehouse_id' => $this->shop->id]);
    $line = $transfer->lines()->create(['product_variant_id' => $this->item->id, 'quantity' => '4']);

    Livewire::test(ViewStockTransfer::class, ['record' => $transfer->getRouteKey()])
        ->assertActionHidden('receive')
        ->callAction('dispatch');

    expect($transfer->fresh()->status)->toBe(TransferStatus::InTransit);

    Livewire::test(ViewStockTransfer::class, ['record' => $transfer->getRouteKey()])
        ->assertActionHidden('dispatch')
        ->callAction('receive', data: ['received' => [$line->id => '3']])
        ->assertHasNoFormErrors();

    expect($transfer->fresh()->status)->toBe(TransferStatus::Received)
        ->and(levelOf($this->item, $this->main))->toBe('6.000')
        ->and(levelOf($this->item, $this->shop))->toBe('3.000');
});

it('counts by scanning and typing, then posts', function () {
    $salt = ProductVariant::factory()->create(['sku' => 'SALT-1']);
    $stock = app(StockService::class);
    $stock->receive($this->item, $this->main, 5, StockMovementType::Purchase);
    $stock->receive($salt, $this->main, 9, StockMovementType::Purchase);

    Livewire::test(CreateStockCount::class)
        ->fillForm(['warehouse_id' => $this->main->id, 'fill_lines' => true])
        ->call('create')
        ->assertHasNoFormErrors();

    $count = StockCount::query()->sole();
    $saltLine = $count->lines()->where('product_variant_id', $salt->id)->sole();

    expect($count->lines()->count())->toBe(2);

    Livewire::test(CountStock::class, ['record' => $count->getRouteKey()])
        ->set('scanData.code', '2000000000022')->call('scan')
        ->set('scanData.code', 'TEA-1')->call('scan')
        ->set('scanData.code', 'NOT-A-CODE')->call('scan')
        ->assertNotified(__('inventory.errors.scan_not_found', ['code' => 'NOT-A-CODE']))
        ->call('updateTableColumnState', 'counted', (string) $saltLine->id, '8')
        ->callAction('post');

    expect($count->fresh()->status)->toBe(DocumentStatus::Posted)
        ->and(levelOf($this->item, $this->main))->toBe('2.000')
        ->and(levelOf($salt, $this->main))->toBe('8.000');

    // Posted counts are history.
    $this->get("/app/{$this->company->slug}/stock-counts/{$count->id}/count")->assertForbidden();
    expect(fn () => $saltLine->fresh()->update(['counted' => '1']))->toThrow(StockException::class);
});

it('filters stock to items at or below their reorder point', function () {
    $low = ProductVariant::factory()->create(['reorder_point' => '5']);
    $fine = ProductVariant::factory()->create(['reorder_point' => '5']);
    $stock = app(StockService::class);
    $stock->receive($low, $this->main, 2, StockMovementType::Purchase);
    $stock->receive($fine, $this->main, 20, StockMovementType::Purchase);

    $lowLevel = StockLevel::query()->where('product_variant_id', $low->id)->sole();
    $fineLevel = StockLevel::query()->where('product_variant_id', $fine->id)->sole();

    Livewire::test(ListStockLevels::class)
        ->assertCanSeeTableRecords([$lowLevel, $fineLevel])
        ->filterTable('low_stock')
        ->assertCanSeeTableRecords([$lowLevel])
        ->assertCanNotSeeTableRecords([$fineLevel]);
});

it('does not delete a warehouse with stock history', function () {
    $empty = Warehouse::factory()->create();
    app(StockService::class)->receive($this->item, $this->shop, 1, StockMovementType::Purchase);

    Livewire::test(ManageWarehouses::class)
        ->assertActionHidden(TestAction::make(DeleteAction::class)->table($this->shop))
        ->assertActionVisible(TestAction::make(DeleteAction::class)->table($empty));
});

it('makes the first warehouse the default and keeps only one default', function () {
    $other = Company::factory()->create();

    asCompany($other, function () {
        $first = Warehouse::factory()->create();
        $second = Warehouse::factory()->create(['is_default' => true]);

        expect($first->fresh()->is_default)->toBeFalse()
            ->and($second->fresh()->is_default)->toBeTrue()
            ->and(Warehouse::default()?->id)->toBe($second->id);
    });
});

it('does not show another company\'s stock or documents', function () {
    $other = Company::factory()->create();
    [$foreignTransfer, $foreignLevel] = asCompany($other, function () {
        $warehouse = Warehouse::factory()->create();
        $variant = ProductVariant::factory()->create();
        app(StockService::class)->receive($variant, $warehouse, 1, StockMovementType::Purchase);

        return [
            StockTransfer::query()->create(['from_warehouse_id' => $warehouse->id, 'to_warehouse_id' => $warehouse->id]),
            StockLevel::query()->sole(),
        ];
    });

    Livewire::test(ListStockLevels::class)->assertCanNotSeeTableRecords([$foreignLevel]);
    $this->get("/app/{$this->company->slug}/stock-transfers/{$foreignTransfer->id}")->assertNotFound();
});

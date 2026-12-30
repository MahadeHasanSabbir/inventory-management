<?php

use App\Actions\Inventory\AddStockCountLines;
use App\Actions\Inventory\DispatchStockTransfer;
use App\Enums\AdjustmentReason;
use App\Enums\CompanyRole;
use App\Enums\StockMovementType;
use App\Enums\TrackingMode;
use App\Models\Batch;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\SerialNumber;
use App\Models\StockAdjustment;
use App\Models\StockCount;
use App\Models\StockTransfer;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Inventory\StockService;

it('renders every inventory page for an owner, in both languages', function (string $locale) {
    [$company, $owner] = companyWithMember(CompanyRole::Owner, ['default_locale' => $locale]);

    [$adjustment, $serial, $transfer, $count] = asCompany($company, function () {
        $warehouse = Warehouse::factory()->create();
        $stock = app(StockService::class);

        $rice = ProductVariant::factory()->for(Product::factory()->tracking(TrackingMode::Batch)->state(['name' => ['en' => 'Rice', 'bn' => 'চাল']]))->create();
        $stock->receive($rice, $warehouse, 3, StockMovementType::Purchase, batch: Batch::factory()->for($rice, 'variant')->create());

        $phone = ProductVariant::factory()->for(Product::factory()->tracking(TrackingMode::Serial))->create();
        $stock->receive($phone, $warehouse, 1, StockMovementType::Purchase, serials: ['SN-1']);

        $adjustment = StockAdjustment::query()->create(['warehouse_id' => $warehouse->id, 'reason' => AdjustmentReason::Found]);
        $adjustment->lines()->create(['product_variant_id' => $rice->id, 'quantity' => '1', 'lot_number' => 'NEW']);

        $other = Warehouse::factory()->create();
        $transfer = StockTransfer::query()->create(['from_warehouse_id' => $warehouse->id, 'to_warehouse_id' => $other->id]);
        $transfer->lines()->create(['product_variant_id' => $phone->id, 'quantity' => '1', 'serials' => ['SN-1']]);
        app(DispatchStockTransfer::class)($transfer, auth()->user() ?? User::factory()->create());

        $count = StockCount::query()->create(['warehouse_id' => $warehouse->id]);
        app(AddStockCountLines::class)($count);

        return [$adjustment, SerialNumber::query()->sole(), $transfer, $count];
    });

    $this->actingAs($owner);

    foreach ([
        'stock', 'stock-history', 'batches', 'serial-numbers', "serial-numbers/{$serial->id}", 'warehouses',
        'stock-adjustments', 'stock-adjustments/create', "stock-adjustments/{$adjustment->id}", "stock-adjustments/{$adjustment->id}/edit",
        'stock-transfers', 'stock-transfers/create', "stock-transfers/{$transfer->id}",
        'stock-counts', 'stock-counts/create', "stock-counts/{$count->id}", "stock-counts/{$count->id}/count",
    ] as $path) {
        $this->get("/app/{$company->slug}/{$path}")->assertOk();
    }
})->with(['en', 'bn']);

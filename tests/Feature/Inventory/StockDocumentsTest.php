<?php

use App\Actions\Inventory\AddStockCountLines;
use App\Actions\Inventory\CancelStockTransfer;
use App\Actions\Inventory\DispatchStockTransfer;
use App\Actions\Inventory\PostStockAdjustment;
use App\Actions\Inventory\PostStockCount;
use App\Actions\Inventory\ReceiveStockTransfer;
use App\Actions\Inventory\ScanIntoStockCount;
use App\Enums\AdjustmentReason;
use App\Enums\CompanyRole;
use App\Enums\DocumentStatus;
use App\Enums\SerialStatus;
use App\Enums\StockMovementType;
use App\Enums\TrackingMode;
use App\Enums\TransferStatus;
use App\Models\Batch;
use App\Models\NumberSequence;
use App\Models\SerialNumber;
use App\Models\StockAdjustment;
use App\Models\StockCount;
use App\Models\StockMovement;
use App\Models\StockTransfer;
use App\Models\Warehouse;
use App\Services\Inventory\StockException;
use App\Services\Inventory\StockService;

beforeEach(function () {
    [$this->company, $this->user] = companyWithMember(CompanyRole::Manager, ['base_currency' => 'BDT']);
    useCompany($this->company);
    $this->actingAs($this->user);
    $this->stock = app(StockService::class);
    $this->main = Warehouse::factory()->create(['name' => 'Main']);
    $this->shop = Warehouse::factory()->create(['name' => 'Shop']);
});

it('numbers documents per company without gaps', function () {
    $first = StockAdjustment::query()->create(['warehouse_id' => $this->main->id, 'reason' => AdjustmentReason::Opening]);
    $second = StockAdjustment::query()->create(['warehouse_id' => $this->main->id, 'reason' => AdjustmentReason::Opening]);
    $transfer = StockTransfer::query()->create(['from_warehouse_id' => $this->main->id, 'to_warehouse_id' => $this->shop->id]);

    expect([$first->number, $second->number, $transfer->number])->toBe(['ADJ-000001', 'ADJ-000002', 'TRF-000001'])
        ->and($first->created_by)->toBe($this->user->id)
        ->and(NumberSequence::query()->count())->toBe(2);
});

it('posts an adjustment with opening stock, a new lot and serials, all at once', function () {
    $plain = stockItem();
    $rice = stockItem(TrackingMode::Batch);
    $phone = stockItem(TrackingMode::Serial);

    $adjustment = StockAdjustment::query()->create(['warehouse_id' => $this->main->id, 'reason' => AdjustmentReason::Opening]);
    $adjustment->lines()->create(['product_variant_id' => $plain->id, 'quantity' => '12', 'unit_cost' => '40']);
    $adjustment->lines()->create(['product_variant_id' => $rice->id, 'quantity' => '5', 'lot_number' => 'R-2026-01', 'expires_on' => '2027-06-30']);
    $adjustment->lines()->create(['product_variant_id' => $phone->id, 'quantity' => '2', 'serials' => ['SN-1', 'SN-2']]);

    app(PostStockAdjustment::class)($adjustment, $this->user);

    $batch = Batch::query()->sole();

    expect($adjustment->fresh()->status)->toBe(DocumentStatus::Posted)
        ->and($adjustment->fresh()->posted_by)->toBe($this->user->id)
        ->and(levelOf($plain, $this->main))->toBe('12.000')
        ->and($plain->fresh()->avg_cost)->toBe('40.000000')
        ->and($batch->lot_number)->toBe('R-2026-01')
        ->and($batch->expires_on->toDateString())->toBe('2027-06-30')
        ->and(levelOf($rice, $this->main, $batch))->toBe('5.000')
        ->and(SerialNumber::query()->pluck('serial')->sort()->values()->all())->toBe(['SN-1', 'SN-2'])
        ->and(StockMovement::query()->where('reference_type', $adjustment->getMorphClass())->count())->toBe(4)
        ->and(fn () => app(PostStockAdjustment::class)($adjustment, $this->user))->toThrow(StockException::class);
});

it('posts nothing when one adjustment line fails', function () {
    $ok = stockItem();
    $short = stockItem();

    $adjustment = StockAdjustment::query()->create(['warehouse_id' => $this->main->id, 'reason' => AdjustmentReason::Damaged]);
    $adjustment->lines()->create(['product_variant_id' => $ok->id, 'quantity' => '3']);
    $adjustment->lines()->create(['product_variant_id' => $short->id, 'quantity' => '-1']);

    expect(fn () => app(PostStockAdjustment::class)($adjustment, $this->user))->toThrow(StockException::class);

    expect(StockMovement::query()->count())->toBe(0)
        ->and(levelOf($ok, $this->main))->toBe('0.000')
        ->and($adjustment->fresh()->status)->toBe(DocumentStatus::Draft);
});

it('moves stock in two steps: in transit after dispatch, at the destination after receipt', function () {
    $item = stockItem();
    $this->stock->receive($item, $this->main, 10, StockMovementType::Purchase, unitCost: '30');

    $transfer = StockTransfer::query()->create(['from_warehouse_id' => $this->main->id, 'to_warehouse_id' => $this->shop->id]);
    $line = $transfer->lines()->create(['product_variant_id' => $item->id, 'quantity' => '6']);

    app(DispatchStockTransfer::class)($transfer, $this->user);

    expect($transfer->fresh()->status)->toBe(TransferStatus::InTransit)
        ->and(levelOf($item, $this->main))->toBe('4.000')
        ->and(levelOf($item, $this->shop))->toBe('0.000')
        ->and($line->fresh()->unit_cost)->toBe('30.000000');

    // Two of the six were lost on the way.
    app(ReceiveStockTransfer::class)($transfer, $this->user, [$line->id => '4']);

    expect($transfer->fresh()->status)->toBe(TransferStatus::Received)
        ->and(levelOf($item, $this->shop))->toBe('4.000')
        ->and($line->fresh()->received_quantity)->toBe('4.000')
        ->and(StockMovement::query()->where('type', StockMovementType::TransferIn)->sole()->unit_cost)->toBe('30.000000');
});

it('splits a batch transfer line by expiry when dispatching', function () {
    $item = stockItem(TrackingMode::Batch);
    $soon = Batch::factory()->for($item, 'variant')->expiresOn(now()->addDays(20)->toDateString())->create();
    $late = Batch::factory()->for($item, 'variant')->expiresOn(now()->addDays(200)->toDateString())->create();
    $this->stock->receive($item, $this->main, 3, StockMovementType::Purchase, batch: $late);
    $this->stock->receive($item, $this->main, 3, StockMovementType::Purchase, batch: $soon);

    $transfer = StockTransfer::query()->create(['from_warehouse_id' => $this->main->id, 'to_warehouse_id' => $this->shop->id]);
    $transfer->lines()->create(['product_variant_id' => $item->id, 'quantity' => '5']);

    app(DispatchStockTransfer::class)($transfer, $this->user);

    expect($transfer->lines()->orderBy('id')->get()->map(fn ($l) => [$l->batch_id, $l->quantity])->all())
        ->toBe([[$soon->id, '3.000'], [$late->id, '2.000']]);

    app(ReceiveStockTransfer::class)($transfer, $this->user);

    expect(levelOf($item, $this->shop, $soon))->toBe('3.000')
        ->and(levelOf($item, $this->shop, $late))->toBe('2.000');
});

it('writes off serials that never arrived', function () {
    $phone = stockItem(TrackingMode::Serial);
    $this->stock->receive($phone, $this->main, 3, StockMovementType::Purchase, serials: ['P-1', 'P-2', 'P-3']);

    $transfer = StockTransfer::query()->create(['from_warehouse_id' => $this->main->id, 'to_warehouse_id' => $this->shop->id]);
    $line = $transfer->lines()->create(['product_variant_id' => $phone->id, 'quantity' => '2', 'serials' => ['P-1', 'P-3']]);

    app(DispatchStockTransfer::class)($transfer, $this->user);
    expect(SerialNumber::query()->where('serial', 'P-1')->sole()->status)->toBe(SerialStatus::InTransit);

    app(ReceiveStockTransfer::class)($transfer, $this->user, receivedSerials: [$line->id => ['P-3']]);

    expect(SerialNumber::query()->where('serial', 'P-3')->sole()->warehouse_id)->toBe($this->shop->id)
        ->and(SerialNumber::query()->where('serial', 'P-1')->sole()->status)->toBe(SerialStatus::WrittenOff)
        ->and(levelOf($phone, $this->shop))->toBe('1.000');
});

it('refuses odd transfers', function () {
    $item = stockItem();
    $this->stock->receive($item, $this->main, 1, StockMovementType::Purchase);

    $same = StockTransfer::query()->create(['from_warehouse_id' => $this->main->id, 'to_warehouse_id' => $this->main->id]);
    $same->lines()->create(['product_variant_id' => $item->id, 'quantity' => '1']);

    $tooMuch = StockTransfer::query()->create(['from_warehouse_id' => $this->main->id, 'to_warehouse_id' => $this->shop->id]);
    $tooMuch->lines()->create(['product_variant_id' => $item->id, 'quantity' => '2']);

    $draft = StockTransfer::query()->create(['from_warehouse_id' => $this->main->id, 'to_warehouse_id' => $this->shop->id]);

    expect(fn () => app(DispatchStockTransfer::class)($same, $this->user))->toThrow(StockException::class, __('inventory.errors.same_warehouse'))
        ->and(fn () => app(DispatchStockTransfer::class)($tooMuch, $this->user))->toThrow(StockException::class)
        ->and(fn () => app(ReceiveStockTransfer::class)($draft, $this->user))->toThrow(StockException::class, __('inventory.errors.not_in_transit'));

    app(CancelStockTransfer::class)($draft);
    expect($draft->fresh()->status)->toBe(TransferStatus::Cancelled);
});

it('runs a stock count: list, scan, post', function () {
    $tea = stockItem(variant: ['barcode' => '2000000000022', 'sku' => 'TEA-1']);
    $salt = stockItem(variant: ['sku' => 'SALT-1']);
    $phone = stockItem(TrackingMode::Serial);
    $this->stock->receive($tea, $this->main, 5, StockMovementType::Purchase);
    $this->stock->receive($salt, $this->main, 8, StockMovementType::Purchase);
    $this->stock->receive($phone, $this->main, 2, StockMovementType::Purchase, serials: ['IM-1', 'IM-2']);

    $count = StockCount::query()->create(['warehouse_id' => $this->main->id]);

    expect(app(AddStockCountLines::class)($count))->toBe(3)
        ->and(app(AddStockCountLines::class)($count))->toBe(0);

    // Sales carry on while counting.
    $this->stock->issue($salt, $this->main, 1, StockMovementType::Sale);

    $scan = app(ScanIntoStockCount::class);
    $scan($count, '2000000000022');
    $scan($count, '2000000000022');
    $scan($count, 'TEA-1');
    $scan($count, 'IM-2');

    expect(fn () => $scan($count, 'IM-2'))->toThrow(StockException::class)
        ->and(fn () => $scan($count, 'NOPE'))->toThrow(StockException::class);

    // Salt is left uncounted.
    expect($count->lines()->where('product_variant_id', $tea->id)->sole()->counted)->toBe('3.000');

    app(PostStockCount::class)($count, $this->user);

    expect($count->fresh()->status)->toBe(DocumentStatus::Posted)
        ->and(levelOf($tea, $this->main))->toBe('3.000')
        ->and(levelOf($salt, $this->main))->toBe('7.000')
        ->and(levelOf($phone, $this->main))->toBe('1.000')
        ->and(SerialNumber::query()->where('serial', 'IM-1')->sole()->status)->toBe(SerialStatus::WrittenOff);
});

it('will not post a count with nothing counted', function () {
    $count = StockCount::query()->create(['warehouse_id' => $this->main->id]);

    expect(fn () => app(PostStockCount::class)($count, $this->user))->toThrow(StockException::class, __('inventory.errors.nothing_counted'));
});

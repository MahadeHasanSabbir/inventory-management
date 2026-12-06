<?php

use App\Enums\SerialStatus;
use App\Enums\StockMovementType;
use App\Enums\TrackingMode;
use App\Events\StockChanged;
use App\Models\Batch;
use App\Models\Company;
use App\Models\ProductVariant;
use App\Models\SerialNumber;
use App\Models\StockLevel;
use App\Models\StockMovement;
use App\Models\StockReservation;
use App\Models\Unit;
use App\Models\Warehouse;
use App\Services\Inventory\StockException;
use App\Services\Inventory\StockService;
use Illuminate\Support\Facades\Event;

beforeEach(function () {
    $this->company = Company::factory()->create(['base_currency' => 'BDT', 'timezone' => 'Asia/Dhaka']);
    useCompany($this->company);
    $this->stock = app(StockService::class);
    $this->warehouse = Warehouse::factory()->create(['name' => 'Main']);
});

function onHand(ProductVariant $variant, ?Warehouse $warehouse = null, ?Batch $batch = null): string
{
    return (string) (StockLevel::query()
        ->where('product_variant_id', $variant->id)
        ->when($warehouse, fn ($q) => $q->where('warehouse_id', $warehouse->id))
        ->when($batch, fn ($q) => $q->where('batch_id', $batch->id))
        ->sum('on_hand'));
}

function stockError(Closure $operation): string
{
    try {
        $operation();
    } catch (StockException $exception) {
        return $exception->reason;
    }

    throw new RuntimeException('Expected a StockException.');
}

it('receives stock, writes the ledger and averages the cost', function () {
    $item = stockItem();

    $this->stock->receive($item, $this->warehouse, 10, StockMovementType::Purchase, unitCost: '100');
    $this->stock->receive($item, $this->warehouse, 30, StockMovementType::Purchase, unitCost: '120');

    $movements = StockMovement::query()->orderBy('id')->get();

    expect(onHand($item))->toBe('40.000')
        ->and($item->fresh()->avg_cost)->toBe('115.000000')
        ->and($item->avg_cost)->toBe('115.000000')
        ->and($movements)->toHaveCount(2)
        ->and($movements[1]->quantity)->toBe('30.000')
        ->and($movements[1]->balance_after)->toBe('40.000')
        ->and($movements[1]->type)->toBe(StockMovementType::Purchase);
});

it('issues stock at the average cost and never below zero', function () {
    $item = stockItem();
    $this->stock->receive($item, $this->warehouse, 5, StockMovementType::Purchase, unitCost: '80');

    [$movement] = $this->stock->issue($item, $this->warehouse, 3, StockMovementType::Sale);

    expect($movement->quantity)->toBe('-3.000')
        ->and($movement->unit_cost)->toBe('80.000000')
        ->and(onHand($item))->toBe('2.000')
        ->and(stockError(fn () => $this->stock->issue($item, $this->warehouse, 3, StockMovementType::Sale)))->toBe('insufficient')
        ->and(onHand($item))->toBe('2.000');
});

it('uses the list cost before anything was received', function () {
    $item = stockItem(variant: ['cost' => '55.50']);

    [$movement] = $this->stock->receive($item, $this->warehouse, 1, StockMovementType::Adjustment);

    expect($movement->unit_cost)->toBe('55.500000');
});

it('keeps whole-unit items whole and allows fractions where the unit does', function () {
    $pieces = stockItem();
    $rice = stockItem(decimal: true);

    expect(stockError(fn () => $this->stock->receive($pieces, $this->warehouse, '1.5', StockMovementType::Purchase)))->toBe('whole_units')
        ->and(stockError(fn () => $this->stock->receive($rice, $this->warehouse, '0', StockMovementType::Purchase)))->toBe('invalid_quantity')
        ->and(stockError(fn () => $this->stock->receive($rice, $this->warehouse, '1.0005', StockMovementType::Purchase)))->toBe('invalid_quantity');

    $this->stock->receive($rice, $this->warehouse, '2.75', StockMovementType::Purchase);

    expect(onHand($rice))->toBe('2.750');
});

it('refuses stock for items that do not track it and for inactive warehouses', function () {
    $service = stockItem();
    $service->product->update(['track_stock' => false]);
    $closed = Warehouse::factory()->inactive()->create();
    $item = stockItem();

    expect(stockError(fn () => $this->stock->receive($service->fresh(), $this->warehouse, 1, StockMovementType::Purchase)))->toBe('not_tracked')
        ->and(stockError(fn () => $this->stock->receive($item, $closed, 1, StockMovementType::Purchase)))->toBe('warehouse_inactive');
});

it('sells batches first-expiry-first-out and skips expired ones', function () {
    $item = stockItem(TrackingMode::Batch);
    $later = Batch::factory()->for($item, 'variant')->expiresOn(now()->addMonths(3)->toDateString())->create();
    $sooner = Batch::factory()->for($item, 'variant')->expiresOn(now()->addMonth()->toDateString())->create();
    $expired = Batch::factory()->for($item, 'variant')->expiresOn(now()->subDays(2)->toDateString())->create();
    $noDate = Batch::factory()->for($item, 'variant')->expiresOn(null)->create();

    foreach ([$later, $sooner, $expired, $noDate] as $batch) {
        $this->stock->receive($item, $this->warehouse, 5, StockMovementType::Purchase, batch: $batch);
    }

    $movements = $this->stock->issue($item, $this->warehouse, 7, StockMovementType::Sale);

    expect(collect($movements)->map(fn ($m) => [$m->batch_id, $m->quantity])->all())->toBe([[$sooner->id, '-5.000'], [$later->id, '-2.000']])
        ->and(onHand($item, batch: $expired))->toBe('5.000');

    // 3 + 5 (no date) are sellable; the expired 5 are not.
    expect(stockError(fn () => $this->stock->issue($item, $this->warehouse, 9, StockMovementType::Sale)))->toBe('insufficient')
        ->and(stockError(fn () => $this->stock->issue($item, $this->warehouse, 1, StockMovementType::Sale, batch: $expired)))->toBe('batch_expired');

    // Expired stock can still be written off.
    $this->stock->issue($item, $this->warehouse, 5, StockMovementType::Adjustment, batch: $expired);
    expect(onHand($item, batch: $expired))->toBe('0.000');
});

it('needs a batch to receive a batch-tracked item, from the same item', function () {
    $item = stockItem(TrackingMode::Batch);
    $other = Batch::factory()->create();

    expect(stockError(fn () => $this->stock->receive($item, $this->warehouse, 1, StockMovementType::Purchase)))->toBe('batch_required')
        ->and(stockError(fn () => $this->stock->receive($item, $this->warehouse, 1, StockMovementType::Purchase, batch: $other)))->toBe('batch_mismatch')
        ->and(stockError(fn () => $this->stock->receive(stockItem(), $this->warehouse, 1, StockMovementType::Purchase, batch: $other)))->toBe('batch_not_allowed');
});

it('tracks every serial-numbered unit through receipt and sale', function () {
    $phone = stockItem(TrackingMode::Serial);

    expect(stockError(fn () => $this->stock->receive($phone, $this->warehouse, 2, StockMovementType::Purchase, serials: ['IMEI-1'])))->toBe('serials_count')
        ->and(stockError(fn () => $this->stock->receive($phone, $this->warehouse, 2, StockMovementType::Purchase, serials: ['IMEI-1', ' IMEI-1 '])))->toBe('serial_duplicate');

    $movements = $this->stock->receive($phone, $this->warehouse, 2, StockMovementType::Purchase, serials: ['IMEI-1', 'IMEI-2']);

    expect($movements)->toHaveCount(2)
        ->and(onHand($phone))->toBe('2.000')
        ->and(stockError(fn () => $this->stock->receive($phone, $this->warehouse, 1, StockMovementType::Purchase, serials: ['IMEI-1'])))->toBe('serial_in_stock');

    $this->stock->issue($phone, $this->warehouse, 1, StockMovementType::Sale, serials: ['IMEI-2']);
    $sold = SerialNumber::query()->where('serial', 'IMEI-2')->sole();

    expect($sold->status)->toBe(SerialStatus::Sold)
        ->and($sold->warehouse_id)->toBeNull()
        ->and($sold->movements()->count())->toBe(2)
        ->and(stockError(fn () => $this->stock->issue($phone, $this->warehouse, 1, StockMovementType::Sale, serials: ['IMEI-2'])))->toBe('serial_not_here')
        ->and(stockError(fn () => $this->stock->receive($phone, $this->warehouse, 1, StockMovementType::SaleReturn, serials: ['IMEI-1'])))->toBe('serial_in_stock')
        ->and(stockError(fn () => $this->stock->receive($phone, $this->warehouse, 1, StockMovementType::SaleReturn, serials: ['NEW-9'])))->toBe('serial_unknown');

    // A customer return brings the sold unit back.
    $this->stock->receive($phone, $this->warehouse, 1, StockMovementType::SaleReturn, serials: ['IMEI-2']);
    expect($sold->fresh()->status)->toBe(SerialStatus::InStock);
});

it('reserves stock for a document and releases or issues it', function () {
    $item = stockItem();
    $order = Warehouse::factory()->create(); // any model works as the reference
    $other = Warehouse::factory()->create();
    $this->stock->receive($item, $this->warehouse, 10, StockMovementType::Purchase);

    $this->stock->reserve($item, $this->warehouse, 8, $order);

    $level = StockLevel::query()->sole();
    expect($level->reserved)->toBe('8.000')
        ->and($level->available)->toBe('2.000')
        ->and(stockError(fn () => $this->stock->reserve($item, $this->warehouse, 3, $other)))->toBe('insufficient')
        ->and(stockError(fn () => $this->stock->issue($item, $this->warehouse, 3, StockMovementType::Sale, reference: $other)))->toBe('insufficient');

    // The order's own issue uses its reservation.
    $this->stock->issue($item, $this->warehouse, 5, StockMovementType::Sale, reference: $order);

    expect($level->fresh()->only(['on_hand', 'reserved', 'available']))->toBe(['on_hand' => '5.000', 'reserved' => '3.000', 'available' => '2.000'])
        ->and(StockReservation::query()->sole()->quantity)->toBe('3.000');

    $this->stock->release($order);

    expect($level->fresh()->reserved)->toBe('0.000')
        ->and(StockReservation::query()->count())->toBe(0);
});

it('reserves batch stock first-expiry-first-out and issues from those batches', function () {
    $item = stockItem(TrackingMode::Batch);
    $order = Warehouse::factory()->create();
    $sooner = Batch::factory()->for($item, 'variant')->expiresOn(now()->addDays(10)->toDateString())->create();
    $later = Batch::factory()->for($item, 'variant')->expiresOn(now()->addDays(90)->toDateString())->create();
    $this->stock->receive($item, $this->warehouse, 4, StockMovementType::Purchase, batch: $later);
    $this->stock->receive($item, $this->warehouse, 4, StockMovementType::Purchase, batch: $sooner);

    $reservations = $this->stock->reserve($item, $this->warehouse, 6, $order);

    expect($reservations->map(fn ($r) => [$r->batch_id, $r->quantity])->all())->toBe([[$sooner->id, '4.000'], [$later->id, '2.000']]);

    $this->stock->issue($item, $this->warehouse, 6, StockMovementType::Sale, reference: $order);

    expect(onHand($item, batch: $sooner))->toBe('0.000')
        ->and(onHand($item, batch: $later))->toBe('2.000')
        ->and(StockLevel::query()->sum('reserved'))->toEqual(0);
});

it('lets only the stock service write stock tables', function () {
    $item = stockItem();

    expect(fn () => StockLevel::query()->create(['product_variant_id' => $item->id, 'warehouse_id' => $this->warehouse->id, 'on_hand' => 5]))
        ->toThrow(LogicException::class);

    [$movement] = $this->stock->receive($item, $this->warehouse, 1, StockMovementType::Purchase);

    expect(fn () => $movement->update(['quantity' => 100]))->toThrow(LogicException::class)
        ->and(fn () => $movement->delete())->toThrow(LogicException::class);
});

it('announces changes with the available stock before and after', function () {
    Event::fake([StockChanged::class]);
    $item = stockItem();

    $this->stock->receive($item, $this->warehouse, 4, StockMovementType::Purchase);
    $this->stock->issue($item, $this->warehouse, 1, StockMovementType::Sale);

    Event::assertDispatched(StockChanged::class, fn (StockChanged $e) => $e->availableBefore === '4.000' && $e->availableAfter === '3.000' && $e->variantId === $item->id);
});

it('sets stock to the counted quantity, even into reserved stock, but not below zero', function () {
    $item = stockItem();
    $order = Warehouse::factory()->create();
    $this->stock->receive($item, $this->warehouse, 10, StockMovementType::Purchase);
    $this->stock->reserve($item, $this->warehouse, 8, $order);

    [$movement] = $this->stock->count($item, $this->warehouse, 6);

    expect($movement->type)->toBe(StockMovementType::Count)
        ->and($movement->quantity)->toBe('-4.000')
        ->and(StockLevel::query()->sole()->only(['on_hand', 'reserved']))->toBe(['on_hand' => '6.000', 'reserved' => '8.000'])
        ->and($this->stock->count($item, $this->warehouse, 6))->toBe([]);

    $this->stock->count($item, $this->warehouse, 0);
    expect(onHand($item))->toBe('0.000');
});

it('counts serial items by the units scanned', function () {
    $phone = stockItem(TrackingMode::Serial);
    $this->stock->receive($phone, $this->warehouse, 3, StockMovementType::Purchase, serials: ['A', 'B', 'C']);

    $this->stock->count($phone, $this->warehouse, null, serials: ['A', 'C', 'D']);

    expect(onHand($phone))->toBe('3.000')
        ->and(SerialNumber::query()->where('serial', 'B')->sole()->status)->toBe(SerialStatus::WrittenOff)
        ->and(SerialNumber::query()->where('serial', 'D')->sole()->status)->toBe(SerialStatus::InStock);
});

it('keeps each company\'s stock apart', function () {
    $item = stockItem();
    $this->stock->receive($item, $this->warehouse, 3, StockMovementType::Purchase);

    useCompany(Company::factory()->create());

    expect(StockLevel::query()->count())->toBe(0)
        ->and(StockMovement::query()->count())->toBe(0);
});

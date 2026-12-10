<?php

namespace App\Services\Inventory;

use App\Enums\SerialStatus;
use App\Enums\StockMovementType;
use App\Enums\TrackingMode;
use App\Events\StockChanged;
use App\Models\Batch;
use App\Models\ProductVariant;
use App\Models\SerialNumber;
use App\Models\StockLevel;
use App\Models\StockMovement;
use App\Models\StockReservation;
use App\Models\Warehouse;
use App\Support\Inventory\Quantity;
use App\Support\Tenancy\ActingUser;
use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;
use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * The only writer of stock: levels, the movement ledger, reservations and
 * serial-number status.
 *
 * Every operation runs in a transaction holding a row lock on the variant, so
 * operations on one variant run one at a time and cannot oversell. Stock never
 * goes below zero, and nothing is sold from expired batches. Every change to
 * on-hand stock writes a movement.
 *
 * Callers that touch several variants in one transaction call lockVariants()
 * first, so locks are always taken in the same order.
 */
final class StockService
{
    public function __construct(
        private readonly AllocationService $allocation,
        private readonly CostingService $costing,
    ) {}

    /**
     * Put stock into a warehouse (purchase, return, transfer in, adjustment, count).
     * The unit cost (base currency) is blended into the variant's average cost.
     *
     * @param  list<string>  $serials  one per unit, for serial-tracked variants
     * @return list<StockMovement>
     */
    public function receive(
        ProductVariant $variant,
        Warehouse $warehouse,
        string|int|BigDecimal $quantity,
        StockMovementType $type,
        string|BigDecimal|null $unitCost = null,
        ?Batch $batch = null,
        array $serials = [],
        ?Model $reference = null,
        ?string $note = null,
    ): array {
        return $this->run($variant, fn (ProductVariant $variant): array => $this->receiveLocked(
            $variant, $warehouse, $this->quantity($variant, $quantity), $type, $unitCost, $batch, $serials, $reference, $note,
        ));
    }

    /**
     * Take stock out of a warehouse (sale, transfer out, adjustment). Batch
     * variants without a batch are picked first-expiry-first-out. Stock the
     * reference has reserved here is used first.
     *
     * @param  list<string>  $serials  one per unit, for serial-tracked variants
     * @return list<StockMovement>
     */
    public function issue(
        ProductVariant $variant,
        Warehouse $warehouse,
        string|int|BigDecimal $quantity,
        StockMovementType $type,
        ?Batch $batch = null,
        array $serials = [],
        ?Model $reference = null,
        ?string $note = null,
    ): array {
        return $this->run($variant, fn (ProductVariant $variant): array => $this->issueLocked(
            $variant, $warehouse, $this->quantity($variant, $quantity), $type, $batch, $serials, $reference, $note,
        ));
    }

    /**
     * Hold available stock for a document until it is issued or released.
     * Batch variants are held first-expiry-first-out from unexpired batches.
     *
     * @return Collection<int, StockReservation>
     */
    public function reserve(
        ProductVariant $variant,
        Warehouse $warehouse,
        string|int|BigDecimal $quantity,
        Model $reference,
        ?Batch $batch = null,
    ): Collection {
        return $this->run($variant, function (ProductVariant $variant) use ($warehouse, $quantity, $reference, $batch): Collection {
            $quantity = $this->quantity($variant, $quantity);
            $this->checkTracking($variant, $quantity, $batch, null, batchRequired: false);

            $reservations = new Collection;

            foreach ($this->allocate($variant, $warehouse, $quantity, $batch, forSale: true) as [$allocatedBatch, $allocated]) {
                $level = $this->level($variant, $warehouse, $allocatedBatch);
                $this->ensureAvailable($variant, $warehouse, $allocated, $this->available($level));

                $level->reserved = $this->decimal(BigDecimal::of($level->reserved)->plus($allocated));
                $level->save();

                $reservations->push(StockReservation::query()->create([
                    'product_variant_id' => $variant->id,
                    'warehouse_id' => $warehouse->id,
                    'batch_id' => $allocatedBatch?->id,
                    'quantity' => $this->decimal($allocated),
                    'reference_type' => $reference->getMorphClass(),
                    'reference_id' => $reference->getKey(),
                ]));
            }

            return $reservations;
        });
    }

    /**
     * Let go of everything a document holds (optionally for one variant only).
     */
    public function release(Model $reference, ?ProductVariant $variant = null): void
    {
        DB::transaction(function () use ($reference, $variant): void {
            $variantIds = StockReservation::query()
                ->whereMorphedTo('reference', $reference)
                ->when($variant, fn ($query) => $query->where('product_variant_id', $variant?->id))
                ->distinct()
                ->pluck('product_variant_id')
                ->sort()
                ->values();

            foreach ($variantIds as $variantId) {
                $this->run(ProductVariant::withTrashed()->findOrFail($variantId), function (ProductVariant $variant) use ($reference): void {
                    $reservations = StockReservation::query()
                        ->whereMorphedTo('reference', $reference)
                        ->where('product_variant_id', $variant->id)
                        ->with(['batch', 'warehouse'])
                        ->lockForUpdate()
                        ->get();

                    foreach ($reservations as $reservation) {
                        $level = $this->level($variant, $reservation->warehouse, $reservation->batch);
                        $level->reserved = $this->decimal(BigDecimal::of($level->reserved)->minus($reservation->quantity));
                        $level->save();
                        $reservation->delete();
                    }
                });
            }
        });
    }

    /**
     * Set stock to what was physically counted, recording the difference as a
     * count movement. Counts may take stock that is reserved (it is not there),
     * but never below zero. For serial variants, $serials is every unit found:
     * missing in-stock serials are written off and newly found ones added.
     *
     * @param  list<string>|null  $serials
     * @return list<StockMovement>
     */
    public function count(
        ProductVariant $variant,
        Warehouse $warehouse,
        string|int|BigDecimal|null $counted,
        ?Batch $batch = null,
        ?array $serials = null,
        ?Model $reference = null,
    ): array {
        return $this->run($variant, function (ProductVariant $variant) use ($warehouse, $counted, $batch, $serials, $reference): array {
            if ($variant->product->tracking_mode === TrackingMode::Serial) {
                $found = $this->serials($serials ?? []);
                $inStock = SerialNumber::query()
                    ->where('product_variant_id', $variant->id)
                    ->where('warehouse_id', $warehouse->id)
                    ->where('status', SerialStatus::InStock)
                    ->lockForUpdate()
                    ->pluck('serial')
                    ->all();

                $missing = array_values(array_diff($inStock, $found));
                $extra = array_values(array_diff($found, $inStock));
                $movements = [];

                if ($missing !== []) {
                    $movements = $this->issueLocked($variant, $warehouse, BigDecimal::of(count($missing)), StockMovementType::Count,
                        batch: null, serials: $missing, reference: $reference, note: null, intoReserved: true);
                }

                if ($extra !== []) {
                    $movements = [...$movements, ...$this->receiveLocked($variant, $warehouse, BigDecimal::of(count($extra)), StockMovementType::Count,
                        unitCost: null, batch: null, serials: $extra, reference: $reference, note: null)];
                }

                return $movements;
            }

            $counted = $this->quantity($variant, $counted ?? 0, allowZero: true);
            $this->checkTracking($variant, $counted, $batch, [], batchRequired: true);

            $difference = $counted->minus($this->level($variant, $warehouse, $batch)->on_hand);

            return match (true) {
                $difference->isPositive() => $this->receiveLocked($variant, $warehouse, $difference, StockMovementType::Count,
                    unitCost: null, batch: $batch, serials: [], reference: $reference, note: null),
                $difference->isNegative() => $this->issueLocked($variant, $warehouse, $difference->abs(), StockMovementType::Count,
                    batch: $batch, serials: [], reference: $reference, note: null, intoReserved: true),
                default => [],
            };
        });
    }

    /**
     * Serials dispatched on a transfer that never arrived.
     *
     * @param  list<string>  $serials
     */
    public function writeOffInTransit(ProductVariant $variant, array $serials): void
    {
        $this->writeOffSerials($variant, $serials, SerialStatus::InTransit, 'serial_not_in_transit');
    }

    /**
     * Sold serials that came back unfit to sell again: they never re-enter stock.
     *
     * @param  list<string>  $serials
     */
    public function writeOffReturned(ProductVariant $variant, array $serials): void
    {
        $this->writeOffSerials($variant, $serials, SerialStatus::Sold, 'serial_not_sold');
    }

    /**
     * Lock variants in id order before a multi-variant operation.
     *
     * @param  iterable<int>  $variantIds
     */
    public function lockVariants(iterable $variantIds): void
    {
        $ids = collect($variantIds)->unique()->sort()->values();

        if ($ids->isNotEmpty()) {
            ProductVariant::withTrashed()->whereKey($ids->all())->orderBy('id')->lockForUpdate()->get();
        }
    }

    /**
     * @param  Closure(ProductVariant): mixed  $callback
     */
    private function run(ProductVariant $variant, Closure $callback): mixed
    {
        return DB::transaction(function () use ($variant, $callback): mixed {
            /** @var ProductVariant $locked */
            $locked = ProductVariant::withTrashed()->with('product.unit')->lockForUpdate()->findOrFail($variant->id);

            $before = $this->total($locked, 'available');
            $result = StockWriteGuard::allow(fn () => $callback($locked));
            $after = $this->total($locked, 'available');

            if ($before !== $after) {
                StockChanged::dispatch($locked->company_id, $locked->id, $before, $after, $locked->reorder_point);
            }

            // Keep the caller's copy in step with the new average cost.
            $variant->setRawAttributes(['avg_cost' => $locked->avg_cost] + $variant->getAttributes(), true);

            return $result;
        });
    }

    /**
     * @param  list<string>  $serials
     */
    private function writeOffSerials(ProductVariant $variant, array $serials, SerialStatus $from, string $problem): void
    {
        $this->run($variant, function (ProductVariant $variant) use ($serials, $from, $problem): void {
            foreach ($this->serials($serials) as $serial) {
                $record = $this->serialRecord($variant, $serial);

                if ($record?->status !== $from) {
                    throw StockException::because($problem, ['serial' => $serial, 'item' => $variant->displayName()]);
                }

                $record->status = SerialStatus::WrittenOff;
                $record->save();
            }
        });
    }

    /**
     * @param  list<string>  $serials
     * @return list<StockMovement>
     */
    private function receiveLocked(
        ProductVariant $variant,
        Warehouse $warehouse,
        BigDecimal $quantity,
        StockMovementType $type,
        string|BigDecimal|null $unitCost,
        ?Batch $batch,
        array $serials,
        ?Model $reference,
        ?string $note,
    ): array {
        $serials = $this->serials($serials);
        $this->checkTracking($variant, $quantity, $batch, $serials, batchRequired: true);

        if (! $warehouse->is_active) {
            throw StockException::because('warehouse_inactive', ['warehouse' => $warehouse->name]);
        }

        $cost = $unitCost === null ? $this->costing->currentCost($variant) : $this->cost($unitCost);
        $records = $this->serialsToReceive($variant, $serials, $type);

        $variant->avg_cost = (string) $this->costing->blend(BigDecimal::of($variant->avg_cost), BigDecimal::of($this->total($variant, 'on_hand')), $quantity, $cost);
        $variant->save();

        $level = $this->level($variant, $warehouse, $batch);

        if ($records === []) {
            return [$this->move($level, $type, $quantity, $cost, null, $reference, $note)];
        }

        $movements = [];

        foreach ($records as $record) {
            $record->fill(['status' => SerialStatus::InStock, 'warehouse_id' => $warehouse->id])->save();
            $movements[] = $this->move($level, $type, BigDecimal::one(), $cost, $record, $reference, $note);
        }

        return $movements;
    }

    /**
     * @param  list<string>  $serials
     * @return list<StockMovement>
     */
    private function issueLocked(
        ProductVariant $variant,
        Warehouse $warehouse,
        BigDecimal $quantity,
        StockMovementType $type,
        ?Batch $batch,
        array $serials,
        ?Model $reference,
        ?string $note,
        bool $intoReserved = false,
    ): array {
        $serials = $this->serials($serials);
        $this->checkTracking($variant, $quantity, $batch, $serials, batchRequired: false);

        $forSale = $type === StockMovementType::Sale;
        $cost = $this->costing->currentCost($variant);

        $reservations = $reference === null ? new Collection : StockReservation::query()
            ->whereMorphedTo('reference', $reference)
            ->where('product_variant_id', $variant->id)
            ->where('warehouse_id', $warehouse->id)
            ->with('batch')
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        if ($forSale) {
            $reservations = $this->dropExpiredReservations($variant, $warehouse, $reservations);
        }

        $movements = [];

        foreach ($this->allocate($variant, $warehouse, $quantity, $batch, $forSale, $reservations) as [$allocatedBatch, $allocated]) {
            $level = $this->level($variant, $warehouse, $allocatedBatch);
            $this->consumeReservations($reservations, $allocatedBatch, $allocated, $level);

            $limit = $intoReserved ? BigDecimal::of($level->on_hand) : $this->available($level);
            $this->ensureAvailable($variant, $warehouse, $allocated, $limit);

            if ($variant->product->tracking_mode !== TrackingMode::Serial) {
                $movements[] = $this->move($level, $type, $allocated->negated(), $cost, null, $reference, $note);

                continue;
            }

            foreach ($serials as $serial) {
                $record = $this->serialRecord($variant, $serial);

                if ($record === null || $record->status !== SerialStatus::InStock || $record->warehouse_id !== $warehouse->id) {
                    throw StockException::because('serial_not_here', ['serial' => $serial, 'warehouse' => $warehouse->name]);
                }

                $record->fill([
                    'status' => match ($type) {
                        StockMovementType::Sale => SerialStatus::Sold,
                        StockMovementType::TransferOut => SerialStatus::InTransit,
                        default => SerialStatus::WrittenOff,
                    },
                    'warehouse_id' => null,
                ])->save();

                $movements[] = $this->move($level, $type, BigDecimal::one()->negated(), $cost, $record, $reference, $note);
            }
        }

        return $movements;
    }

    /**
     * Where the stock comes from: list of [batch or null, quantity].
     *
     * @param  Collection<int, StockReservation>|null  $reservations  batches the reference already holds are used first
     * @return list<array{0: Batch|null, 1: BigDecimal}>
     */
    private function allocate(ProductVariant $variant, Warehouse $warehouse, BigDecimal $quantity, ?Batch $batch, bool $forSale, ?Collection $reservations = null): array
    {
        if ($variant->product->tracking_mode !== TrackingMode::Batch) {
            return [[null, $quantity]];
        }

        if ($batch !== null) {
            if ($forSale && $batch->isExpired()) {
                throw StockException::because('batch_expired', [
                    'lot' => $batch->lot_number,
                    'item' => $variant->displayName(),
                    'date' => (string) $batch->expires_on?->toDateString(),
                ]);
            }

            return [[$batch, $quantity]];
        }

        /** @var array<int, array{0: Batch, 1: BigDecimal}> $byBatch */
        $byBatch = [];
        $remaining = $quantity;

        foreach ($reservations ?? [] as $reservation) {
            if ($remaining->isZero() || $reservation->batch === null) {
                continue;
            }

            $take = BigDecimal::min($reservation->quantity, $remaining);
            $byBatch[$reservation->batch->id] = [$reservation->batch, ($byBatch[$reservation->batch->id][1] ?? BigDecimal::zero())->plus($take)];
            $remaining = $remaining->minus($take);
        }

        if ($remaining->isPositive()) {
            foreach ($this->allocation->fefo($variant, $warehouse, $remaining, skipExpired: $forSale) as $picked) {
                $id = $picked['batch']->id;
                $byBatch[$id] = [$picked['batch'], ($byBatch[$id][1] ?? BigDecimal::zero())->plus($picked['quantity'])];
            }
        }

        return array_values($byBatch);
    }

    /**
     * Expired lots cannot be sold: a sale lets go of what its reference held
     * in them (so it is picked from other lots) and keeps the rest.
     *
     * @param  Collection<int, StockReservation>  $reservations
     * @return Collection<int, StockReservation>
     */
    private function dropExpiredReservations(ProductVariant $variant, Warehouse $warehouse, Collection $reservations): Collection
    {
        return $reservations->reject(function (StockReservation $reservation) use ($variant, $warehouse): bool {
            if ($reservation->batch === null || ! $reservation->batch->isExpired()) {
                return false;
            }

            $level = $this->level($variant, $warehouse, $reservation->batch);
            $level->reserved = $this->decimal(BigDecimal::of($level->reserved)->minus($reservation->quantity));
            $level->save();
            $reservation->delete();

            return true;
        })->values();
    }

    /**
     * Turn up to $quantity of the reference's reservations on this level back
     * into available stock, so the issue can take it.
     *
     * @param  Collection<int, StockReservation>  $reservations
     */
    private function consumeReservations(Collection $reservations, ?Batch $batch, BigDecimal $quantity, StockLevel $level): void
    {
        $remaining = $quantity;

        foreach ($reservations as $reservation) {
            if ($remaining->isZero() || $reservation->batch_id !== $batch?->id || ! BigDecimal::of($reservation->quantity)->isPositive()) {
                continue;
            }

            $held = BigDecimal::of($reservation->quantity);
            $take = BigDecimal::min($held, $remaining);
            $remaining = $remaining->minus($take);

            $level->reserved = $this->decimal(BigDecimal::of($level->reserved)->minus($take)); // saved by move()

            if ($take->isEqualTo($held)) {
                $reservation->delete();
                $reservation->quantity = '0';
            } else {
                $reservation->quantity = $this->decimal($held->minus($take));
                $reservation->save();
            }
        }
    }

    private function move(StockLevel $level, StockMovementType $type, BigDecimal $quantity, BigDecimal $unitCost, ?SerialNumber $serial, ?Model $reference, ?string $note): StockMovement
    {
        $level->on_hand = $this->decimal(BigDecimal::of($level->on_hand)->plus($quantity));
        $level->save();

        return StockMovement::query()->create([
            'product_variant_id' => $level->product_variant_id,
            'warehouse_id' => $level->warehouse_id,
            'batch_id' => $level->batch_id,
            'serial_number_id' => $serial?->id,
            'type' => $type,
            'quantity' => $this->decimal($quantity),
            'unit_cost' => (string) $unitCost->toScale(CostingService::SCALE),
            'balance_after' => $level->on_hand,
            'reference_type' => $reference?->getMorphClass(),
            'reference_id' => $reference?->getKey(),
            'user_id' => ActingUser::id(),
            'note' => $note,
        ]);
    }

    /**
     * The (locked) stock level row, created empty if missing. Safe without a
     * race because the variant row is already locked.
     */
    private function level(ProductVariant $variant, Warehouse $warehouse, ?Batch $batch): StockLevel
    {
        return StockLevel::query()
            ->at($variant->id, $warehouse->id, $batch?->id)
            ->lockForUpdate()
            ->first()
            ?? StockLevel::query()->create([
                'product_variant_id' => $variant->id,
                'warehouse_id' => $warehouse->id,
                'batch_id' => $batch?->id,
            ]);
    }

    private function available(StockLevel $level): BigDecimal
    {
        // Worked out here: the generated column is stale after an unsaved change.
        return BigDecimal::of($level->on_hand)->minus($level->reserved);
    }

    private function ensureAvailable(ProductVariant $variant, Warehouse $warehouse, BigDecimal $needed, BigDecimal $available): void
    {
        if ($needed->isGreaterThan($available)) {
            throw StockException::because('insufficient', [
                'item' => $variant->displayName(),
                'warehouse' => $warehouse->name,
                'available' => $this->decimal($available->isNegative() ? BigDecimal::zero() : $available),
                'requested' => $this->decimal($needed),
            ]);
        }
    }

    /**
     * @param  'available'|'on_hand'  $column
     */
    private function total(ProductVariant $variant, string $column): string
    {
        return $this->decimal(BigDecimal::of((string) (StockLevel::query()->where('product_variant_id', $variant->id)->sum($column) ?: '0')));
    }

    /**
     * Check the batch and serials fit the variant's tracking mode.
     *
     * @param  list<string>|null  $serials  null: serials are not checked (reservations)
     */
    private function checkTracking(ProductVariant $variant, BigDecimal $quantity, ?Batch $batch, ?array $serials, bool $batchRequired): void
    {
        $product = $variant->product;
        $item = ['item' => $variant->displayName()];

        if (! $product->track_stock) {
            throw StockException::because('not_tracked', $item);
        }

        if ($batch !== null && $product->tracking_mode !== TrackingMode::Batch) {
            throw StockException::because('batch_not_allowed', $item);
        }

        if ($batch !== null && $batch->product_variant_id !== $variant->id) {
            throw StockException::because('batch_mismatch', $item);
        }

        if ($batch === null && $batchRequired && $product->tracking_mode === TrackingMode::Batch) {
            throw StockException::because('batch_required', $item);
        }

        if ($serials === null) {
            return;
        }

        if ($product->tracking_mode === TrackingMode::Serial) {
            if (! $quantity->isEqualTo(count($serials))) {
                throw StockException::because('serials_count', $item + ['count' => (string) $quantity->toBigInteger(), 'given' => count($serials)]);
            }
        } elseif ($serials !== []) {
            throw StockException::because('serials_not_allowed', $item);
        }
    }

    /**
     * Serial records to put into stock: existing units coming back, or new ones
     * (only from purchases, adjustments and counts).
     *
     * @param  list<string>  $serials
     * @return list<SerialNumber>
     */
    private function serialsToReceive(ProductVariant $variant, array $serials, StockMovementType $type): array
    {
        $records = [];

        foreach ($serials as $serial) {
            $record = $this->serialRecord($variant, $serial);

            $problem = match (true) {
                $record === null => in_array($type, [StockMovementType::Purchase, StockMovementType::Adjustment, StockMovementType::Count], true) ? null : 'serial_unknown',
                $record->status === SerialStatus::InStock => 'serial_in_stock',
                $type === StockMovementType::TransferIn => $record->status === SerialStatus::InTransit ? null : 'serial_not_in_transit',
                $record->status === SerialStatus::InTransit => 'serial_in_transit',
                $type === StockMovementType::SaleReturn => $record->status === SerialStatus::Sold ? null : 'serial_not_sold',
                default => null,
            };

            if ($problem !== null) {
                throw StockException::because($problem, ['serial' => $serial, 'item' => $variant->displayName()]);
            }

            $records[] = $record ?? new SerialNumber(['product_variant_id' => $variant->id, 'serial' => $serial]);
        }

        return $records;
    }

    private function serialRecord(ProductVariant $variant, string $serial): ?SerialNumber
    {
        return SerialNumber::query()
            ->where('product_variant_id', $variant->id)
            ->where('serial', $serial)
            ->lockForUpdate()
            ->first();
    }

    /**
     * Trimmed, non-empty serials; a repeat is an error (a double scan).
     *
     * @param  array<int, string>  $serials
     * @return list<string>
     */
    private function serials(array $serials): array
    {
        $clean = [];

        foreach ($serials as $serial) {
            $serial = SerialNumber::normalise($serial);

            if ($serial === '') {
                continue;
            }

            if (in_array($serial, $clean, true)) {
                throw StockException::because('serial_duplicate', ['serial' => $serial]);
            }

            $clean[] = $serial;
        }

        return $clean;
    }

    private function quantity(ProductVariant $variant, string|int|BigDecimal $quantity, bool $allowZero = false): BigDecimal
    {
        $value = Quantity::parse($quantity, $allowZero);
        if (! $variant->allowsFractions() && ! $value->getFractionalPart()->isZero()) {
            throw StockException::because('whole_units', ['item' => $variant->displayName()]);
        }

        return $value;
    }

    private function cost(string|BigDecimal $cost): BigDecimal
    {
        try {
            $value = BigDecimal::of((string) $cost)->toScale(CostingService::SCALE);
        } catch (MathException) {
            throw StockException::because('invalid_cost');
        }

        if ($value->isNegative()) {
            throw StockException::because('invalid_cost');
        }

        return $value;
    }

    private function decimal(BigDecimal $value): string
    {
        return (string) $value->toScale(Quantity::SCALE);
    }
}

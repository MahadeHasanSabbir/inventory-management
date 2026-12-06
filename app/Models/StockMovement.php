<?php

namespace App\Models;

use App\Enums\StockMovementType;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\WrittenByStockService;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * One line of the stock ledger. Append-only: never updated or deleted.
 *
 * @property int $id
 * @property int $company_id
 * @property int $product_variant_id
 * @property int $warehouse_id
 * @property int|null $batch_id
 * @property int|null $serial_number_id
 * @property StockMovementType $type
 * @property string $quantity
 * @property string $unit_cost
 * @property string $balance_after
 * @property string|null $reference_type
 * @property int|null $reference_id
 * @property int|null $user_id
 * @property string|null $note
 * @property Carbon $created_at
 * @property-read ProductVariant $variant
 * @property-read Warehouse $warehouse
 * @property-read Batch|null $batch
 * @property-read SerialNumber|null $serialNumber
 */
#[Fillable([
    'product_variant_id', 'warehouse_id', 'batch_id', 'serial_number_id', 'type', 'quantity',
    'unit_cost', 'balance_after', 'reference_type', 'reference_id', 'user_id', 'note',
])]
class StockMovement extends Model
{
    use BelongsToCompany, WrittenByStockService;

    public const UPDATED_AT = null;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'batch_id' => null,
        'serial_number_id' => null,
        'reference_type' => null,
        'reference_id' => null,
        'user_id' => null,
        'note' => null,
    ];

    protected function casts(): array
    {
        return [
            'type' => StockMovementType::class,
            'quantity' => 'decimal:3',
            'unit_cost' => 'decimal:6',
            'balance_after' => 'decimal:3',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Stock movements are append-only.'));
        static::deleting(fn () => throw new LogicException('Stock movements are append-only.'));
    }

    /**
     * @return BelongsTo<ProductVariant, $this>
     */
    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id')->withTrashed();
    }

    /**
     * @return BelongsTo<Warehouse, $this>
     */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    /**
     * @return BelongsTo<Batch, $this>
     */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(Batch::class);
    }

    /**
     * @return BelongsTo<SerialNumber, $this>
     */
    public function serialNumber(): BelongsTo
    {
        return $this->belongsTo(SerialNumber::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * The document that caused the movement (adjustment, transfer, count, order...).
     *
     * @return MorphTo<Model, $this>
     */
    public function reference(): MorphTo
    {
        return $this->morphTo();
    }
}

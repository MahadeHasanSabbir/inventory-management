<?php

namespace App\Models;

use App\Enums\TransferStatus;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasDocumentNumber;
use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Moves stock between warehouses in two steps: dispatch takes it out of the
 * source (in transit), receive puts what arrived into the destination.
 *
 * @property int $id
 * @property int $company_id
 * @property string $number
 * @property int $from_warehouse_id
 * @property int $to_warehouse_id
 * @property TransferStatus $status
 * @property string|null $note
 * @property Carbon|null $dispatched_at
 * @property int|null $dispatched_by
 * @property Carbon|null $received_at
 * @property int|null $received_by
 * @property int|null $created_by
 * @property-read Warehouse $fromWarehouse
 * @property-read Warehouse $toWarehouse
 */
#[Fillable(['from_warehouse_id', 'to_warehouse_id', 'note'])]
class StockTransfer extends Model
{
    use BelongsToCompany, HasDocumentNumber, RecordsActivity;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'draft',
        'note' => null,
    ];

    public static function numberPrefix(): string
    {
        return 'TRF-';
    }

    protected function casts(): array
    {
        return [
            'status' => TransferStatus::class,
            'dispatched_at' => 'datetime',
            'received_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Warehouse, $this>
     */
    public function fromWarehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'from_warehouse_id');
    }

    /**
     * @return BelongsTo<Warehouse, $this>
     */
    public function toWarehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'to_warehouse_id');
    }

    /**
     * @return HasMany<StockTransferLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(StockTransferLine::class);
    }

    public function isDraft(): bool
    {
        return $this->status === TransferStatus::Draft;
    }
}

<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\WrittenByStockService;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Stock held for a document (an order) until it is issued or released. The
 * stock level's "reserved" is the sum of its reservations.
 *
 * @property int $id
 * @property int $company_id
 * @property int $product_variant_id
 * @property int $warehouse_id
 * @property int|null $batch_id
 * @property string $quantity
 * @property string $reference_type
 * @property int $reference_id
 * @property-read Batch|null $batch
 */
#[Fillable(['product_variant_id', 'warehouse_id', 'batch_id', 'quantity', 'reference_type', 'reference_id'])]
class StockReservation extends Model
{
    use BelongsToCompany, WrittenByStockService;

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:3',
        ];
    }

    /**
     * @return BelongsTo<Batch, $this>
     */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(Batch::class);
    }

    /**
     * @return BelongsTo<Warehouse, $this>
     */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function reference(): MorphTo
    {
        return $this->morphTo();
    }
}

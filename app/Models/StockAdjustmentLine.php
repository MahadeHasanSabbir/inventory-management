<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\LockedOncePosted;
use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $company_id
 * @property int $stock_adjustment_id
 * @property int $product_variant_id
 * @property int|null $batch_id
 * @property string|null $lot_number
 * @property Carbon|null $manufactured_on
 * @property Carbon|null $expires_on
 * @property string $quantity
 * @property string|null $unit_cost
 * @property list<string>|null $serials
 * @property-read StockAdjustment $document
 * @property-read ProductVariant $variant
 * @property-read Batch|null $batch
 */
#[Fillable([
    'product_variant_id', 'batch_id', 'lot_number', 'manufactured_on', 'expires_on',
    'quantity', 'unit_cost', 'serials',
])]
class StockAdjustmentLine extends Model
{
    use BelongsToCompany, LockedOncePosted, RecordsActivity;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'batch_id' => null,
        'lot_number' => null,
        'manufactured_on' => null,
        'expires_on' => null,
        'unit_cost' => null,
        'serials' => null,
    ];

    protected function casts(): array
    {
        return [
            'manufactured_on' => 'date',
            'expires_on' => 'date',
            'quantity' => 'decimal:3',
            'unit_cost' => 'decimal:6',
            'serials' => 'array',
        ];
    }

    /**
     * @return BelongsTo<StockAdjustment, $this>
     */
    public function document(): BelongsTo
    {
        return $this->belongsTo(StockAdjustment::class, 'stock_adjustment_id');
    }

    /**
     * @return BelongsTo<ProductVariant, $this>
     */
    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id')->withTrashed();
    }

    /**
     * @return BelongsTo<Batch, $this>
     */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(Batch::class);
    }
}

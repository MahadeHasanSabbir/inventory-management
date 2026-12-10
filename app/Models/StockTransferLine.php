<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $company_id
 * @property int $stock_transfer_id
 * @property int $product_variant_id
 * @property int|null $batch_id
 * @property string $quantity
 * @property string|null $received_quantity
 * @property string|null $unit_cost
 * @property list<string>|null $serials
 * @property list<string>|null $received_serials
 * @property-read ProductVariant $variant
 * @property-read Batch|null $batch
 */
#[Fillable(['product_variant_id', 'batch_id', 'quantity', 'serials'])]
class StockTransferLine extends Model
{
    use BelongsToCompany, RecordsActivity;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'batch_id' => null,
        'received_quantity' => null,
        'unit_cost' => null,
        'serials' => null,
        'received_serials' => null,
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:3',
            'received_quantity' => 'decimal:3',
            'unit_cost' => 'decimal:6',
            'serials' => 'array',
            'received_serials' => 'array',
        ];
    }

    /**
     * @return BelongsTo<StockTransfer, $this>
     */
    public function transfer(): BelongsTo
    {
        return $this->belongsTo(StockTransfer::class, 'stock_transfer_id');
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

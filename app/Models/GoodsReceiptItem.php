<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What arrived of one order line: quantity, the lot it came in and its serials.
 *
 * @property int $id
 * @property int $company_id
 * @property int $goods_receipt_id
 * @property int $purchase_order_item_id
 * @property int $product_variant_id
 * @property int|null $batch_id
 * @property string $quantity
 * @property string $unit_cost
 * @property list<string>|null $serials
 * @property-read ProductVariant $variant
 * @property-read Batch|null $batch
 */
#[Fillable(['purchase_order_item_id', 'product_variant_id', 'batch_id', 'quantity', 'unit_cost', 'serials'])]
class GoodsReceiptItem extends Model
{
    use BelongsToCompany;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'batch_id' => null,
        'serials' => null,
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:3',
            'unit_cost' => 'decimal:6',
            'serials' => 'array',
        ];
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

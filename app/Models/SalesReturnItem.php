<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\RecordsActivity;
use Brick\Money\Money;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What came back of one sales line: how much, from which lot, its serials,
 * and whether it went back into stock or was written off.
 *
 * @property int $id
 * @property int $company_id
 * @property int $sales_return_id
 * @property int $sales_order_item_id
 * @property int $product_variant_id
 * @property int|null $batch_id
 * @property string $quantity
 * @property bool $restock
 * @property string $unit_cost
 * @property int $credit
 * @property list<string>|null $serials
 * @property-read SalesReturn $salesReturn
 * @property-read ProductVariant $variant
 * @property-read Batch|null $batch
 */
#[Fillable(['sales_order_item_id', 'product_variant_id', 'batch_id', 'quantity', 'restock', 'unit_cost', 'credit', 'serials'])]
class SalesReturnItem extends Model
{
    use BelongsToCompany, RecordsActivity;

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
            'restock' => 'boolean',
            'unit_cost' => 'decimal:6',
            'credit' => 'integer',
            'serials' => 'array',
        ];
    }

    /**
     * @return BelongsTo<SalesReturn, $this>
     */
    public function salesReturn(): BelongsTo
    {
        return $this->belongsTo(SalesReturn::class);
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

    /**
     * The credit in the return's currency.
     */
    public function creditAmount(): Money
    {
        return Money::ofMinor($this->credit, $this->salesReturn->currency);
    }
}

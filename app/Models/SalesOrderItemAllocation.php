<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Support\Inventory\Quantity;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Part of a sales line as it shipped: from one lot, or one serial-numbered
 * unit. Returns go back against these.
 *
 * @property int $id
 * @property int $company_id
 * @property int $sales_order_item_id
 * @property int|null $batch_id
 * @property int|null $serial_number_id
 * @property string $quantity
 * @property string $returned_quantity
 * @property-read SalesOrderItem $item
 * @property-read Batch|null $batch
 * @property-read SerialNumber|null $serialNumber
 */
#[Fillable(['batch_id', 'serial_number_id', 'quantity', 'returned_quantity'])]
class SalesOrderItemAllocation extends Model
{
    use BelongsToCompany;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'batch_id' => null,
        'serial_number_id' => null,
        'returned_quantity' => '0',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:3',
            'returned_quantity' => 'decimal:3',
        ];
    }

    /**
     * @return BelongsTo<SalesOrderItem, $this>
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(SalesOrderItem::class, 'sales_order_item_id');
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

    public function returnable(): BigDecimal
    {
        return BigDecimal::of($this->quantity)->minus($this->returned_quantity)->toScale(Quantity::SCALE);
    }
}

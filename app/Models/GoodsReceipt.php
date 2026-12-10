<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasDocumentNumber;
use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Goods that arrived against a purchase order. Created already posted by
 * ReceivePurchaseOrder; the stock movements refer to it.
 *
 * @property int $id
 * @property int $company_id
 * @property string $number
 * @property int $purchase_order_id
 * @property int $warehouse_id
 * @property Carbon $received_on
 * @property string|null $supplier_reference
 * @property string|null $note
 * @property int|null $created_by
 * @property-read PurchaseOrder $purchaseOrder
 * @property-read Warehouse $warehouse
 */
#[Fillable(['purchase_order_id', 'warehouse_id', 'received_on', 'supplier_reference', 'note'])]
class GoodsReceipt extends Model
{
    use BelongsToCompany, HasDocumentNumber, RecordsActivity;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'supplier_reference' => null,
        'note' => null,
    ];

    public static function numberPrefix(): string
    {
        return 'GRN-';
    }

    protected function casts(): array
    {
        return [
            'received_on' => 'date',
        ];
    }

    /**
     * @return BelongsTo<PurchaseOrder, $this>
     */
    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    /**
     * @return BelongsTo<Warehouse, $this>
     */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    /**
     * @return HasMany<GoodsReceiptItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(GoodsReceiptItem::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}

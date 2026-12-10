<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasDocumentNumber;
use App\Models\Concerns\RecordsActivity;
use App\Support\Money\MoneyCast;
use Brick\Money\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Goods a customer sent back from a shipped order. Created by
 * ReturnSalesOrder; restocked items' stock movements refer to it.
 *
 * @property int $id
 * @property int $company_id
 * @property string $number
 * @property int $sales_order_id
 * @property int $warehouse_id
 * @property Carbon $returned_on
 * @property string|null $note
 * @property string $currency
 * @property Money $credit_total
 * @property Money $base_credit_total
 * @property int|null $created_by
 * @property-read SalesOrder $salesOrder
 * @property-read Warehouse $warehouse
 */
class SalesReturn extends Model
{
    use BelongsToCompany, HasDocumentNumber, RecordsActivity;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'note' => null,
        'credit_total' => 0,
        'base_credit_total' => 0,
    ];

    public static function numberPrefix(): string
    {
        return 'RET-';
    }

    protected function casts(): array
    {
        return [
            'returned_on' => 'date',
            'credit_total' => MoneyCast::class.':currency',
            'base_credit_total' => MoneyCast::class,
        ];
    }

    /**
     * @return BelongsTo<SalesOrder, $this>
     */
    public function salesOrder(): BelongsTo
    {
        return $this->belongsTo(SalesOrder::class);
    }

    /**
     * @return BelongsTo<Warehouse, $this>
     */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    /**
     * @return HasMany<SalesReturnItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(SalesReturnItem::class)->chaperone('salesReturn');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}

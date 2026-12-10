<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasDocumentNumber;
use App\Models\Concerns\RecordsActivity;
use App\Support\Tenancy\CurrentCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * The bill for a shipped sales order, issued when it is fulfilled. Its lines,
 * amounts and payments are the order's; the invoice adds the number and the
 * dates the customer pays by.
 *
 * @property int $id
 * @property int $company_id
 * @property string $number
 * @property int $sales_order_id
 * @property Carbon $issued_on
 * @property Carbon $due_on
 * @property int|null $created_by
 * @property-read SalesOrder $salesOrder
 */
class Invoice extends Model
{
    use BelongsToCompany, HasDocumentNumber, RecordsActivity;

    public static function numberPrefix(): string
    {
        return 'INV-';
    }

    protected function casts(): array
    {
        return [
            'issued_on' => 'date',
            'due_on' => 'date',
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
     * Past its due date with money still owed (the order must be loaded).
     */
    public function isOverdue(): bool
    {
        return $this->due_on->toDateString() < app(CurrentCompany::class)->require()->today()->toDateString()
            && $this->salesOrder->balance()->isPositive();
    }
}

<?php

namespace App\Models;

use App\Enums\PaymentKind;
use App\Enums\PaymentMethod;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasDocumentNumber;
use App\Models\Concerns\RecordsActivity;
use App\Support\Money\MoneyCast;
use Brick\Money\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Money taken for a sales order, or paid back. Recorded by RecordSalesPayment
 * and never changed: a mistake is put right with a refund.
 *
 * @property int $id
 * @property int $company_id
 * @property string $number
 * @property int $sales_order_id
 * @property int|null $pos_session_id
 * @property PaymentKind $kind
 * @property PaymentMethod $method
 * @property string $currency
 * @property Money $amount
 * @property Money|null $tendered
 * @property Money $base_amount
 * @property Carbon $paid_on
 * @property string|null $reference
 * @property string|null $note
 * @property int|null $created_by
 * @property-read SalesOrder $salesOrder
 */
class SalesPayment extends Model
{
    use BelongsToCompany, HasDocumentNumber, RecordsActivity;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'pos_session_id' => null,
        'tendered' => null,
        'reference' => null,
        'note' => null,
    ];

    public static function numberPrefix(): string
    {
        return 'PAY-';
    }

    protected function casts(): array
    {
        return [
            'kind' => PaymentKind::class,
            'method' => PaymentMethod::class,
            'amount' => MoneyCast::class.':currency',
            'tendered' => MoneyCast::class.':currency',
            'base_amount' => MoneyCast::class,
            'paid_on' => 'date',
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
     * Change handed back from cash tendered, if any.
     */
    public function change(): ?Money
    {
        return $this->tendered?->minus($this->amount);
    }
}

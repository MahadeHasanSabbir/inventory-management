<?php

namespace App\Models;

use App\Enums\ShopPaymentStatus;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\RecordsActivity;
use App\Support\Money\MoneyCast;
use Brick\Money\Money;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One visit to the payment page for an online order. Only ShopPayments
 * changes it, once the gateway itself confirms the payment.
 *
 * @property int $id
 * @property int $company_id
 * @property int $sales_order_id
 * @property string $transaction_id
 * @property ShopPaymentStatus $status
 * @property string $currency
 * @property Money $amount
 * @property string $return_url
 * @property string|null $store_id the SSLCommerz store it was opened with; only that one knows of it
 * @property bool $is_sandbox a test: no money moves
 * @property string|null $validation_id
 * @property string|null $bank_transaction_id
 * @property string|null $paid_with e.g. BKASH-BKash
 * @property bool $is_risky the gateway advises checking with the customer first
 * @property Carbon|null $paid_at
 * @property Carbon|null $refunded_at
 * @property Carbon|null $checked_at
 * @property Carbon $created_at
 * @property-read SalesOrder $salesOrder
 */
#[Fillable(['sales_order_id', 'transaction_id', 'status', 'currency', 'amount', 'return_url', 'store_id', 'is_sandbox'])]
class ShopPayment extends Model
{
    use BelongsToCompany, RecordsActivity;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'store_id' => null,
        'is_sandbox' => false,
        'validation_id' => null,
        'bank_transaction_id' => null,
        'paid_with' => null,
        'is_risky' => false,
        'paid_at' => null,
        'refunded_at' => null,
        'checked_at' => null,
    ];

    protected function casts(): array
    {
        return [
            'status' => ShopPaymentStatus::class,
            'amount' => MoneyCast::class.':currency',
            'is_sandbox' => 'boolean',
            'is_risky' => 'boolean',
            'paid_at' => 'datetime',
            'refunded_at' => 'datetime',
            'checked_at' => 'datetime',
        ];
    }

    /**
     * @return list<string>
     */
    protected function activityIgnoredChanges(): array
    {
        return ['checked_at', 'updated_at'];
    }

    /**
     * @return BelongsTo<SalesOrder, $this>
     */
    public function salesOrder(): BelongsTo
    {
        return $this->belongsTo(SalesOrder::class);
    }
}

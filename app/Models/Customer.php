<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\IsTradingParty;
use App\Models\Concerns\RecordsActivity;
use Database\Factories\CustomerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Someone the company sells to. Orders default to the customer's currency;
 * invoices fall due after the customer's payment terms.
 *
 * @property int $id
 * @property int $company_id
 * @property string $name
 * @property string|null $code
 * @property string|null $contact_name
 * @property string|null $email
 * @property string|null $phone
 * @property string|null $address
 * @property string|null $tax_number
 * @property string $currency
 * @property int|null $payment_terms_days
 * @property string|null $note
 * @property bool $is_active
 */
#[Fillable([
    'name', 'code', 'contact_name', 'email', 'phone', 'address', 'tax_number',
    'currency', 'payment_terms_days', 'note', 'is_active',
])]
class Customer extends Model
{
    use BelongsToCompany, IsTradingParty, RecordsActivity;

    /** @use HasFactory<CustomerFactory> */
    use HasFactory;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'code' => null,
        'contact_name' => null,
        'email' => null,
        'phone' => null,
        'address' => null,
        'tax_number' => null,
        'payment_terms_days' => null,
        'note' => null,
        'is_active' => true,
    ];

    protected function casts(): array
    {
        return [
            'payment_terms_days' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return HasMany<SalesOrder, $this>
     */
    public function salesOrders(): HasMany
    {
        return $this->hasMany(SalesOrder::class);
    }
}

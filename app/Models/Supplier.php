<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Database\Factories\SupplierFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Someone the company buys from. Orders default to the supplier's currency.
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
 * @property int|null $lead_time_days
 * @property string|null $note
 * @property bool $is_active
 */
#[Fillable([
    'name', 'code', 'contact_name', 'email', 'phone', 'address', 'tax_number',
    'currency', 'lead_time_days', 'note', 'is_active',
])]
class Supplier extends Model
{
    use BelongsToCompany;

    /** @use HasFactory<SupplierFactory> */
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
        'lead_time_days' => null,
        'note' => null,
        'is_active' => true,
    ];

    protected function casts(): array
    {
        return [
            'lead_time_days' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Supplier $supplier): void {
            $supplier->name = trim($supplier->name);
            $supplier->code = filled($supplier->code) ? strtoupper(trim($supplier->code)) : null;
            $supplier->currency = strtoupper($supplier->currency);
        });
    }

    /**
     * @return HasMany<PurchaseOrder, $this>
     */
    public function purchaseOrders(): HasMany
    {
        return $this->hasMany(PurchaseOrder::class);
    }

    public function label(): string
    {
        return $this->code === null ? $this->name : "{$this->name} ({$this->code})";
    }
}

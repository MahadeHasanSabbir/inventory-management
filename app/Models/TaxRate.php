<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\RecordsActivity;
use App\Support\Decimal;
use Database\Factories\TaxRateFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A named tax percentage, e.g. "VAT 15%". How it applies to prices is decided by the sales flow.
 *
 * @property int $id
 * @property string $name
 * @property string $rate
 * @property bool $is_active
 */
#[Fillable(['name', 'rate', 'is_active'])]
class TaxRate extends Model
{
    use BelongsToCompany, RecordsActivity;

    /** @use HasFactory<TaxRateFactory> */
    use HasFactory;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'is_active' => true,
    ];

    protected function casts(): array
    {
        return [
            'rate' => 'decimal:4',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return HasMany<Product, $this>
     */
    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    public function label(): string
    {
        return $this->name.' ('.self::formatRate($this->rate).')';
    }

    /**
     * "15%", "7.125%": a stored percentage without trailing zeros.
     */
    public static function formatRate(string $rate): string
    {
        return Decimal::trim($rate).'%';
    }
}

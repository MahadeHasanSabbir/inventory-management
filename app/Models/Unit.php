<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\RecordsActivity;
use App\Models\Concerns\Translatable;
use Database\Factories\UnitFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A unit of measure, e.g. "pcs" or "kg". Decimal quantities only when allows_decimal.
 *
 * @property int $id
 * @property string $name
 * @property string $code
 * @property bool $allows_decimal
 */
#[Fillable(['name', 'code', 'allows_decimal'])]
class Unit extends Model
{
    use BelongsToCompany, RecordsActivity, Translatable;

    /** @use HasFactory<UnitFactory> */
    use HasFactory;

    /**
     * @var list<string>
     */
    public array $translatable = ['name'];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'allows_decimal' => false,
    ];

    protected function casts(): array
    {
        return [
            'allows_decimal' => 'boolean',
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
        return "{$this->name} ({$this->code})";
    }
}

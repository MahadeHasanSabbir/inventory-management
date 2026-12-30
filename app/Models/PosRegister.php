<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\RecordsActivity;
use Database\Factories\PosRegisterFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A till: cashiers open a session on it to sell, taking stock from its warehouse.
 *
 * @property int $id
 * @property int $company_id
 * @property string $name
 * @property int $warehouse_id
 * @property string|null $receipt_footer
 * @property bool $is_active
 * @property-read Warehouse $warehouse
 * @property-read PosSession|null $openSession
 */
#[Fillable(['name', 'warehouse_id', 'receipt_footer', 'is_active'])]
class PosRegister extends Model
{
    use BelongsToCompany, RecordsActivity;

    /** @use HasFactory<PosRegisterFactory> */
    use HasFactory;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'receipt_footer' => null,
        'is_active' => true,
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (PosRegister $register): void {
            $register->name = trim($register->name);
        });
    }

    /**
     * @return BelongsTo<Warehouse, $this>
     */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    /**
     * @return HasMany<PosSession, $this>
     */
    public function sessions(): HasMany
    {
        return $this->hasMany(PosSession::class);
    }

    /**
     * The session selling on it now, if any (at most one at a time).
     *
     * @return HasOne<PosSession, $this>
     */
    public function openSession(): HasOne
    {
        return $this->hasOne(PosSession::class)->whereNull('closed_at');
    }
}

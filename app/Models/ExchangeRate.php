<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\RecordsActivity;
use App\Support\Tenancy\ActingUser;
use Database\Factories\ExchangeRateFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * 1 unit of `currency` = `rate` units of the company's base currency, from `effective_on`.
 *
 * @property int $id
 * @property int $company_id
 * @property string $currency
 * @property string $rate
 * @property Carbon $effective_on
 */
#[Fillable(['currency', 'rate', 'effective_on'])]
class ExchangeRate extends Model
{
    use BelongsToCompany, RecordsActivity;

    /** @use HasFactory<ExchangeRateFactory> */
    use HasFactory;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'created_by' => null,
    ];

    protected function casts(): array
    {
        return [
            'rate' => 'decimal:10',
            'effective_on' => 'date',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (ExchangeRate $rate): void {
            $rate->created_by ??= ActingUser::id();
        });
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}

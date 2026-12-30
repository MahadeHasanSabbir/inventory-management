<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\RecordsActivity;
use App\Support\Tenancy\CurrentCompany;
use Database\Factories\BatchFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A lot of a batch-tracked variant, with optional manufacturing and expiry dates.
 *
 * @property int $id
 * @property int $company_id
 * @property int $product_variant_id
 * @property string $lot_number
 * @property Carbon|null $manufactured_on
 * @property Carbon|null $expires_on
 * @property-read ProductVariant $variant
 */
#[Fillable(['product_variant_id', 'lot_number', 'manufactured_on', 'expires_on'])]
class Batch extends Model
{
    use BelongsToCompany, RecordsActivity;

    /** @use HasFactory<BatchFactory> */
    use HasFactory;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'manufactured_on' => null,
        'expires_on' => null,
    ];

    protected function casts(): array
    {
        return [
            'manufactured_on' => 'date',
            'expires_on' => 'date',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Batch $batch): void {
            $batch->lot_number = trim($batch->lot_number);
        });
    }

    /**
     * @return BelongsTo<ProductVariant, $this>
     */
    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id')->withTrashed();
    }

    /**
     * @return HasMany<StockLevel, $this>
     */
    public function stockLevels(): HasMany
    {
        return $this->hasMany(StockLevel::class);
    }

    /**
     * Today in the company's timezone: expiry is a calendar date where the stock is.
     */
    public static function today(): Carbon
    {
        return app(CurrentCompany::class)->get()?->today() ?? Carbon::now(config('app.timezone'))->startOfDay();
    }

    /**
     * Expired on or before today: the expiry date is the last day it may be sold.
     */
    public function isExpired(): bool
    {
        return $this->expires_on !== null && $this->expires_on->toDateString() < self::today()->toDateString();
    }

    /**
     * Colour for showing the expiry date: danger once expired, warning within
     * the company's alert window, otherwise none.
     */
    public function expiryColor(): ?string
    {
        if ($this->expires_on === null) {
            return null;
        }

        if ($this->isExpired()) {
            return 'danger';
        }

        $alertDays = app(CurrentCompany::class)->require()->expiryAlertDays();

        return $this->expires_on->lte(self::today()->addDays($alertDays)) ? 'warning' : null;
    }

    /**
     * Limit a batches query to those expiring within $days (including already expired).
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public static function whereExpiringWithin(Builder $query, int $days): Builder
    {
        return $query->whereNotNull('expires_on')->whereDate('expires_on', '<=', self::today()->addDays($days)->toDateString());
    }

    /**
     * The variant's lot with this number, created with the given dates if new.
     * An existing lot keeps its dates.
     */
    public static function forLot(int $variantId, string $lotNumber, mixed $manufacturedOn = null, mixed $expiresOn = null): self
    {
        return static::query()->firstOrCreate(
            ['product_variant_id' => $variantId, 'lot_number' => trim($lotNumber)],
            ['manufactured_on' => $manufacturedOn, 'expires_on' => $expiresOn],
        );
    }

    public function label(): string
    {
        return $this->expires_on === null
            ? $this->lot_number
            : __('inventory.batch_label', ['lot' => $this->lot_number, 'date' => $this->expires_on->toDateString()]);
    }
}

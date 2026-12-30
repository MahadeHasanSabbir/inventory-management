<?php

namespace App\Models;

use App\Enums\SerialStatus;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\WrittenByStockService;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One unit of a serial-tracked variant. Created and moved by StockService only.
 *
 * @property int $id
 * @property int $company_id
 * @property int $product_variant_id
 * @property string $serial
 * @property SerialStatus $status
 * @property int|null $warehouse_id
 * @property-read ProductVariant $variant
 * @property-read Warehouse|null $warehouse
 */
#[Fillable(['product_variant_id', 'serial', 'status', 'warehouse_id'])]
class SerialNumber extends Model
{
    use BelongsToCompany, WrittenByStockService;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'warehouse_id' => null,
    ];

    protected function casts(): array
    {
        return [
            'status' => SerialStatus::class,
        ];
    }

    /**
     * @return BelongsTo<ProductVariant, $this>
     */
    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id')->withTrashed();
    }

    /**
     * @return BelongsTo<Warehouse, $this>
     */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    /**
     * @return HasMany<StockMovement, $this>
     */
    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    /**
     * Normalise a typed or scanned serial.
     */
    public static function normalise(string $serial): string
    {
        return trim($serial);
    }

    /**
     * Serials as entered on a form line: normalised, blanks dropped. Repeats
     * are kept, so the stock service can report a double scan.
     *
     * @return list<string>
     */
    public static function normaliseList(mixed $serials): array
    {
        return array_values(array_filter(
            array_map(fn ($serial): string => self::normalise((string) $serial), (array) ($serials ?? [])),
            fn (string $serial): bool => $serial !== '',
        ));
    }
}

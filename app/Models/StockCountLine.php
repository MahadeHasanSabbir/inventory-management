<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\LockedOncePosted;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $company_id
 * @property int $stock_count_id
 * @property int $product_variant_id
 * @property int|null $batch_id
 * @property string $expected
 * @property string|null $counted
 * @property list<string>|null $serials
 * @property-read StockCount $document
 * @property-read ProductVariant $variant
 * @property-read Batch|null $batch
 */
#[Fillable(['product_variant_id', 'batch_id', 'expected', 'counted', 'serials'])]
class StockCountLine extends Model
{
    use BelongsToCompany, LockedOncePosted;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'batch_id' => null,
        'expected' => '0',
        'counted' => null,
        'serials' => null,
    ];

    protected function casts(): array
    {
        return [
            'expected' => 'decimal:3',
            'counted' => 'decimal:3',
            'serials' => 'array',
        ];
    }

    /**
     * @return BelongsTo<StockCount, $this>
     */
    public function document(): BelongsTo
    {
        return $this->belongsTo(StockCount::class, 'stock_count_id');
    }

    /**
     * @return BelongsTo<ProductVariant, $this>
     */
    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id')->withTrashed();
    }

    /**
     * @return BelongsTo<Batch, $this>
     */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(Batch::class);
    }
}

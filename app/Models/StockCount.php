<?php

namespace App\Models;

use App\Enums\DocumentStatus;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasDocumentNumber;
use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A stock-take of one warehouse. Trading continues while counting; posting
 * sets each counted line's stock to the counted quantity.
 *
 * @property int $id
 * @property int $company_id
 * @property string $number
 * @property int $warehouse_id
 * @property DocumentStatus $status
 * @property string|null $note
 * @property Carbon|null $posted_at
 * @property int|null $posted_by
 * @property int|null $created_by
 * @property-read Warehouse $warehouse
 */
#[Fillable(['warehouse_id', 'note'])]
class StockCount extends Model
{
    use BelongsToCompany, HasDocumentNumber, RecordsActivity;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'draft',
        'note' => null,
    ];

    public static function numberPrefix(): string
    {
        return 'CNT-';
    }

    protected function casts(): array
    {
        return [
            'status' => DocumentStatus::class,
            'posted_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Warehouse, $this>
     */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    /**
     * @return HasMany<StockCountLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(StockCountLine::class);
    }

    /**
     * The line for an item (and batch), added with the current on-hand as expected if missing.
     */
    public function lineFor(int $variantId, ?int $batchId): StockCountLine
    {
        return $this->lines()
            ->where('product_variant_id', $variantId)
            ->where('batch_id', $batchId)
            ->lockForUpdate()
            ->first()
            ?? $this->lines()->create([
                'product_variant_id' => $variantId,
                'batch_id' => $batchId,
                'expected' => (string) (StockLevel::query()->at($variantId, $this->warehouse_id, $batchId)->value('on_hand') ?? '0'),
            ]);
    }

    public function isDraft(): bool
    {
        return $this->status === DocumentStatus::Draft;
    }
}

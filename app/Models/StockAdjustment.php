<?php

namespace App\Models;

use App\Enums\AdjustmentReason;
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
 * Adds or removes stock in one warehouse for a reason (opening stock, damage,
 * loss...). Editable as a draft; posting moves the stock.
 *
 * @property int $id
 * @property int $company_id
 * @property string $number
 * @property int $warehouse_id
 * @property AdjustmentReason $reason
 * @property string|null $note
 * @property DocumentStatus $status
 * @property Carbon|null $posted_at
 * @property int|null $posted_by
 * @property int|null $created_by
 * @property-read Warehouse $warehouse
 */
#[Fillable(['warehouse_id', 'reason', 'note'])]
class StockAdjustment extends Model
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
        return 'ADJ-';
    }

    protected function casts(): array
    {
        return [
            'reason' => AdjustmentReason::class,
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
     * @return HasMany<StockAdjustmentLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(StockAdjustmentLine::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function postedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by');
    }

    public function isDraft(): bool
    {
        return $this->status === DocumentStatus::Draft;
    }
}

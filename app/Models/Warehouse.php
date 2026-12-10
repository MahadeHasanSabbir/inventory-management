<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\RecordsActivity;
use App\Support\Tenancy\CurrentCompany;
use Database\Factories\WarehouseFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A place that holds stock: a shop, store room or warehouse.
 *
 * @property int $id
 * @property int $company_id
 * @property string $name
 * @property string $code
 * @property string|null $address
 * @property bool $is_active
 * @property bool $is_default
 */
#[Fillable(['name', 'code', 'address', 'is_active', 'is_default'])]
class Warehouse extends Model
{
    use BelongsToCompany, RecordsActivity;

    /** @use HasFactory<WarehouseFactory> */
    use HasFactory;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'address' => null,
        'is_active' => true,
        'is_default' => false,
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'is_default' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Warehouse $warehouse): void {
            $warehouse->code = strtoupper(trim($warehouse->code));

            // The first warehouse becomes the default; setting another as default unsets the old one.
            if (! $warehouse->exists && ! static::query()->exists()) {
                $warehouse->is_default = true;
            }

            if ($warehouse->is_default) {
                $warehouse->is_active = true;
            }
        });

        static::saved(function (Warehouse $warehouse): void {
            if ($warehouse->is_default && ($warehouse->wasRecentlyCreated || $warehouse->wasChanged('is_default'))) {
                static::query()->whereKeyNot($warehouse->getKey())->where('is_default', true)->update(['is_default' => false]);
            }
        });
    }

    /**
     * The company's default warehouse, used when none is chosen.
     */
    public static function default(): ?self
    {
        return static::query()->where('is_default', true)->first()
            ?? static::query()->where('is_active', true)->orderBy('id')->first();
    }

    /**
     * The active warehouse with this id, else the default one when no id is given.
     */
    public static function activeOrDefault(int|string|null $id): ?self
    {
        return filled($id)
            ? static::query()->where('is_active', true)->find($id)
            : static::default();
    }

    /**
     * Give a company its MAIN warehouse if it has none yet.
     */
    public static function ensureDefaultFor(Company $company): self
    {
        return app(CurrentCompany::class)->runAs($company, fn (): self => static::query()->firstOrCreate(
            ['code' => 'MAIN'],
            ['name' => __('inventory.default_warehouse_name')],
        ));
    }

    public function label(): string
    {
        return "{$this->name} ({$this->code})";
    }

    /**
     * @return HasMany<StockMovement, $this>
     */
    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    /**
     * Whether anything has ever been stocked here (then it can only be deactivated).
     */
    public function hasHistory(): bool
    {
        return $this->movements()->exists();
    }
}

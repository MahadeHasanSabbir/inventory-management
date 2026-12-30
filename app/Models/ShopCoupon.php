<?php

namespace App\Models;

use App\Enums\ShopCouponType;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\RecordsActivity;
use App\Support\Money\MoneyCast;
use Brick\Money\Money;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A code customers of the online shop enter for a discount or free delivery.
 * Whether it applies to a cart: App\Services\Shop\ShopCoupons.
 *
 * @property int $id
 * @property int $company_id
 * @property string $code upper case
 * @property ShopCouponType $type
 * @property string|null $percent
 * @property Money|null $minimum goods before the discount, with tax
 * @property Carbon|null $starts_at
 * @property Carbon|null $ends_at
 * @property int|null $max_uses
 * @property int|null $max_uses_per_phone
 * @property bool $is_active
 */
#[Fillable(['code', 'type', 'percent', 'minimum', 'starts_at', 'ends_at', 'max_uses', 'max_uses_per_phone', 'is_active'])]
class ShopCoupon extends Model
{
    use BelongsToCompany, RecordsActivity;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'type' => 'percent',
        'percent' => null,
        'minimum' => null,
        'starts_at' => null,
        'ends_at' => null,
        'max_uses' => null,
        'max_uses_per_phone' => null,
        'is_active' => true,
    ];

    protected function casts(): array
    {
        return [
            'type' => ShopCouponType::class,
            'percent' => 'decimal:2',
            'minimum' => MoneyCast::class,
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'max_uses' => 'integer',
            'max_uses_per_phone' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (ShopCoupon $coupon): void {
            $coupon->code = self::normaliseCode($coupon->code);

            if ($coupon->type !== ShopCouponType::Percent) {
                $coupon->percent = null;
            }
        });
    }

    public static function normaliseCode(string $code): string
    {
        return mb_strtoupper(trim($code));
    }

    /**
     * @return HasMany<ShopCouponUse, $this>
     */
    public function uses(): HasMany
    {
        return $this->hasMany(ShopCouponUse::class);
    }
}

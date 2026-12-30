<?php

namespace App\Services\Shop;

use App\Models\ShopCoupon;
use App\Support\Money\MoneyFormatter;
use Brick\Money\Money;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Decides whether a coupon applies to a cart.
 */
final class ShopCoupons
{
    /**
     * @param  Money  $goods  the cart before any discount, with tax
     * @param  string|null  $phone  as BdPhone writes it; without it the limit per customer isn't checked
     * @param  bool  $lock  hold the coupon until the transaction ends, so its last use can't be given twice
     *
     * @throws ShopException when it doesn't
     */
    public function apply(string $code, Money $goods, ?string $phone = null, bool $lock = false): ShopCoupon
    {
        $coupon = ShopCoupon::query()
            ->where('code', ShopCoupon::normaliseCode($code))
            ->when($lock, fn ($query) => $query->lockForUpdate())
            ->first();

        if ($coupon === null || ! $coupon->is_active || $coupon->starts_at?->isFuture()) {
            throw ShopException::because('coupon_invalid');
        }

        if ($coupon->ends_at?->isPast()) {
            throw ShopException::because('coupon_expired');
        }

        // Locked, so uses committed since this transaction began are counted too.
        $uses = fn (): HasMany => $coupon->uses()->when($lock, fn ($query) => $query->sharedLock());

        if (($coupon->max_uses !== null && $uses()->count() >= $coupon->max_uses)
            || ($coupon->max_uses_per_phone !== null && $phone !== null && $uses()->where('phone', $phone)->count() >= $coupon->max_uses_per_phone)) {
            throw ShopException::because('coupon_used_up');
        }

        if ($coupon->minimum !== null && $goods->isLessThan($coupon->minimum)) {
            throw ShopException::because('coupon_minimum_not_met', ['amount' => MoneyFormatter::format($coupon->minimum)]);
        }

        return $coupon;
    }
}

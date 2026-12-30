<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * What a coupon of the online shop gives.
 */
enum ShopCouponType: string implements HasLabel
{
    case Percent = 'percent';
    case FreeDelivery = 'free_delivery';

    public function getLabel(): string
    {
        return __('shop.coupon_types.'.$this->value);
    }
}

<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Where an online order's parcel is. Shipping the order makes it shipped, and
 * taking all of its goods back makes it returned; staff set the rest.
 */
enum DeliveryStatus: string implements HasColor, HasLabel
{
    case Pending = 'pending';
    case Packed = 'packed';
    case Shipped = 'shipped';
    case Delivered = 'delivered';
    case Returned = 'returned';

    public function getLabel(): string
    {
        return __('shop.delivery_statuses.'.$this->value);
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Pending => 'gray',
            self::Packed => 'info',
            self::Shipped => 'warning',
            self::Delivered => 'success',
            self::Returned => 'danger',
        };
    }
}

<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Where a serial-numbered unit is in its life. Reservations hold quantities,
 * not specific serials: a serial is picked when it is issued.
 */
enum SerialStatus: string implements HasColor, HasLabel
{
    case InStock = 'in_stock';
    case InTransit = 'in_transit';
    case Sold = 'sold';
    case WrittenOff = 'written_off';

    public function getLabel(): string
    {
        return __('inventory.serial_statuses.'.$this->value);
    }

    public function getColor(): string
    {
        return match ($this) {
            self::InStock => 'success',
            self::InTransit => 'warning',
            self::Sold => 'info',
            self::WrittenOff => 'danger',
        };
    }
}

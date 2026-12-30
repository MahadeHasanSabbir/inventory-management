<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * A transfer is dispatched from one warehouse, travels, then is received at the other.
 */
enum TransferStatus: string implements HasColor, HasLabel
{
    case Draft = 'draft';
    case InTransit = 'in_transit';
    case Received = 'received';
    case Cancelled = 'cancelled';

    public function getLabel(): string
    {
        return __('inventory.transfer_statuses.'.$this->value);
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Draft => 'gray',
            self::InTransit => 'warning',
            self::Received => 'success',
            self::Cancelled => 'danger',
        };
    }
}

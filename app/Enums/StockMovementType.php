<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Why stock moved. The quantity on the movement carries the direction.
 */
enum StockMovementType: string implements HasColor, HasLabel
{
    case Purchase = 'purchase';
    case Sale = 'sale';
    case SaleReturn = 'sale_return';
    case Adjustment = 'adjustment';
    case TransferOut = 'transfer_out';
    case TransferIn = 'transfer_in';
    case Count = 'count';

    public function getLabel(): string
    {
        return __('inventory.movement_types.'.$this->value);
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Purchase, self::SaleReturn, self::TransferIn => 'success',
            self::Sale, self::TransferOut => 'warning',
            self::Adjustment, self::Count => 'gray',
        };
    }
}

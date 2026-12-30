<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum AdjustmentReason: string implements HasLabel
{
    case Opening = 'opening';
    case Found = 'found';
    case Damaged = 'damaged';
    case Expired = 'expired';
    case Lost = 'lost';
    case Correction = 'correction';
    case Other = 'other';

    public function getLabel(): string
    {
        return __('inventory.reasons.'.$this->value);
    }
}

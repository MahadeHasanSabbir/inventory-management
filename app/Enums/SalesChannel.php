<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Where a sale was made: entered in the panel, rung up at a till, or sent by a shop through the API.
 */
enum SalesChannel: string implements HasLabel
{
    case Manual = 'manual';
    case Pos = 'pos';
    case Api = 'api';

    public function getLabel(): string
    {
        return __('sales.channels.'.$this->value);
    }
}

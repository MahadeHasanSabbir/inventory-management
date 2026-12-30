<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum PaymentKind: string implements HasColor, HasLabel
{
    case Payment = 'payment';
    case Refund = 'refund';

    public function getLabel(): string
    {
        return __('sales.payment_kinds.'.$this->value);
    }

    public function getColor(): string
    {
        return $this === self::Payment ? 'success' : 'warning';
    }
}

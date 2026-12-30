<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum PaymentMethod: string implements HasLabel
{
    case Cash = 'cash';
    case Card = 'card';
    // bKash, Nagad, Rocket...
    case Mobile = 'mobile';
    case Bank = 'bank';
    case Cheque = 'cheque';
    case Other = 'other';

    public function getLabel(): string
    {
        return __('sales.payment_methods.'.$this->value);
    }
}

<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * How a customer of the online shop chose to pay.
 */
enum ShopPaymentMethod: string implements HasLabel
{
    case CashOnDelivery = 'cod';
    case SslCommerz = 'sslcommerz';

    public function getLabel(): string
    {
        return __('shop.payment_methods.'.$this->value);
    }
}

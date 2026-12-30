<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * One attempt to pay an online order. RefundDue: the money arrived but the
 * order could not take it (cancelled or already paid), so it has to go back.
 */
enum ShopPaymentStatus: string implements HasColor, HasLabel
{
    case Pending = 'pending';
    case Failed = 'failed';
    case Paid = 'paid';
    case RefundDue = 'refund_due';
    case Refunded = 'refunded';

    public function getLabel(): string
    {
        return __('shop.payment_statuses.'.$this->value);
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Pending => 'gray',
            self::Failed, self::RefundDue => 'danger',
            self::Paid => 'success',
            self::Refunded => 'info',
        };
    }
}

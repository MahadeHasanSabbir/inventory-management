<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * How the money stands on a sales order: what was paid against what is due
 * (the total less credit for returns).
 */
enum PaymentStatus: string implements HasColor, HasLabel
{
    case Unpaid = 'unpaid';
    case Partial = 'partial';
    case Paid = 'paid';
    // Paid more than is now due (after a return): the customer is owed a refund.
    case RefundDue = 'refund_due';

    public function getLabel(): string
    {
        return __('sales.payment_statuses.'.$this->value);
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Unpaid => 'danger',
            self::Partial => 'warning',
            self::Paid => 'success',
            self::RefundDue => 'info',
        };
    }
}

<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * draft → confirmed (stock reserved) → fulfilled (shipped and invoiced) →
 * completed (nothing left to pay or refund). Drafts and confirmed orders can
 * be cancelled. A payment or return moves an order between fulfilled and
 * completed.
 */
enum SalesOrderStatus: string implements HasColor, HasLabel
{
    case Draft = 'draft';
    case Confirmed = 'confirmed';
    case Fulfilled = 'fulfilled';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    public function getLabel(): string
    {
        return __('sales.statuses.'.$this->value);
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Draft => 'gray',
            self::Confirmed => 'info',
            self::Fulfilled => 'warning',
            self::Completed => 'success',
            self::Cancelled => 'danger',
        };
    }

    public function isCancellable(): bool
    {
        return in_array($this, [self::Draft, self::Confirmed], true);
    }

    /**
     * Shipped: goods can come back, and the order has an invoice.
     */
    public function isFulfilled(): bool
    {
        return $this === self::Fulfilled || $this === self::Completed;
    }

    /**
     * Payments can be taken: confirmed (an advance) or shipped.
     */
    public function acceptsPayments(): bool
    {
        return $this === self::Confirmed || $this->isFulfilled();
    }
}

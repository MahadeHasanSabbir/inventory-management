<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * draft → ordered → partially received → received. A draft, or an order with
 * nothing received, can be cancelled; a partially received order can be
 * closed when the rest will not come.
 */
enum PurchaseOrderStatus: string implements HasColor, HasLabel
{
    case Draft = 'draft';
    case Ordered = 'ordered';
    case PartiallyReceived = 'partially_received';
    case Received = 'received';
    case Closed = 'closed';
    case Cancelled = 'cancelled';

    public function getLabel(): string
    {
        return __('purchasing.statuses.'.$this->value);
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Draft => 'gray',
            self::Ordered => 'info',
            self::PartiallyReceived => 'warning',
            self::Received => 'success',
            self::Closed => 'gray',
            self::Cancelled => 'danger',
        };
    }

    /**
     * Goods can still arrive against the order.
     */
    public function isOpen(): bool
    {
        return in_array($this, self::open(), true);
    }

    /**
     * Nothing has been received yet: any receipt moves an order past Ordered.
     */
    public function isCancellable(): bool
    {
        return in_array($this, [self::Draft, self::Ordered], true);
    }

    /**
     * @return list<self>
     */
    public static function open(): array
    {
        return [self::Ordered, self::PartiallyReceived];
    }
}

<?php

namespace App\Enums;

use Carbon\CarbonInterface;
use Filament\Support\Contracts\HasLabel;

enum BillingInterval: string implements HasLabel
{
    case Month = 'month';
    case Year = 'year';

    public function getLabel(): string
    {
        return __('billing.intervals.'.$this->value);
    }

    /**
     * The end of a period of this length starting at $start.
     */
    public function after(CarbonInterface $start): CarbonInterface
    {
        return $this === self::Year ? $start->copy()->addYearNoOverflow() : $start->copy()->addMonthNoOverflow();
    }
}

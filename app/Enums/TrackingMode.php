<?php

namespace App\Enums;

use Filament\Support\Contracts\HasDescription;
use Filament\Support\Contracts\HasLabel;

/**
 * How individual units of a product are told apart in stock.
 */
enum TrackingMode: string implements HasDescription, HasLabel
{
    /** Units are interchangeable: only quantities are kept. */
    case None = 'none';

    /** Units belong to lots with optional manufacturing and expiry dates (sold first-expiry-first-out). */
    case Batch = 'batch';

    /** Every unit has its own serial number. */
    case Serial = 'serial';

    public function getLabel(): string
    {
        return __('catalog.tracking.'.$this->value);
    }

    public function getDescription(): string
    {
        return __('catalog.tracking_help.'.$this->value);
    }
}

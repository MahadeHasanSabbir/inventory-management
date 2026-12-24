<?php

namespace App\Enums;

use Filament\Support\Contracts\HasDescription;
use Filament\Support\Contracts\HasLabel;

/**
 * How the online shop shows a category's products.
 */
enum ShopLayout: string implements HasDescription, HasLabel
{
    case Compact = 'compact';
    case Standard = 'standard';
    case Gallery = 'gallery';

    public function getLabel(): string
    {
        return __('shop.layouts.'.$this->value);
    }

    public function getDescription(): string
    {
        return __('shop.layout_help.'.$this->value);
    }
}

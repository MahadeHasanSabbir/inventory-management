<?php

namespace App\Enums;

use Filament\Support\Contracts\HasDescription;
use Filament\Support\Contracts\HasLabel;

/**
 * What a page of the online shop is for.
 */
enum ShopPageType: string implements HasDescription, HasLabel
{
    case Page = 'page';
    case Post = 'post';
    case Landing = 'landing';

    public function getLabel(): string
    {
        return __('shop.page_types.'.$this->value);
    }

    public function getDescription(): string
    {
        return __('shop.page_type_help.'.$this->value);
    }
}

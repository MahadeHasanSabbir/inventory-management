<?php

namespace App\Enums;

use App\Enums\Concerns\ListsValues;
use Filament\Support\Contracts\HasDescription;
use Filament\Support\Contracts\HasLabel;

/**
 * What an API token may do. Stored on the token as Sanctum abilities and
 * required per route (see routes/api.php).
 */
enum ApiAbility: string implements HasDescription, HasLabel
{
    use ListsValues;

    case CatalogRead = 'catalog:read';
    case StockRead = 'stock:read';
    case OrdersRead = 'orders:read';
    case OrdersWrite = 'orders:write';
    case CustomersWrite = 'customers:write';
    // The online shop's own API (docs/shop-api).
    case ShopRead = 'shop:read';
    case ShopWrite = 'shop:write';

    public function getLabel(): string
    {
        return $this->value;
    }

    public function getDescription(): string
    {
        return __('api.abilities.'.str_replace(':', '_', $this->value));
    }

    /**
     * The Sanctum route middleware requiring this ability.
     */
    public function middleware(): string
    {
        return 'abilities:'.$this->value;
    }
}

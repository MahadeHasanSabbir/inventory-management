<?php

namespace App\Enums;

use App\Enums\Concerns\ListsValues;
use Filament\Support\Contracts\HasDescription;
use Filament\Support\Contracts\HasLabel;

/**
 * Events a webhook endpoint can subscribe to.
 */
enum WebhookEvent: string implements HasDescription, HasLabel
{
    use ListsValues;

    case StockChanged = 'stock.changed';
    case ProductUpdated = 'product.updated';
    case OrderStatusChanged = 'order.status_changed';
    case ShopUpdated = 'shop.updated';
    case OrderDeliveryChanged = 'order.delivery_changed';

    public function getLabel(): string
    {
        return $this->value;
    }

    public function getDescription(): string
    {
        return __('api.webhook_events.'.str_replace('.', '_', $this->value));
    }
}

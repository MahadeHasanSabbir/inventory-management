<?php

namespace App\Notifications;

use App\Models\Company;
use App\Models\ProductVariant;
use Filament\Notifications\Notification as FilamentNotification;
use Illuminate\Notifications\Notification;

/**
 * In-app alert: a variant's available stock fell to its reorder point or below.
 */
class LowStockNotification extends Notification
{
    public function __construct(
        public readonly Company $company,
        public readonly ProductVariant $variant,
        public readonly string $available,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * Built in the recipient's language (the notification sender switches locale).
     *
     * @return array<string, mixed>
     */
    public function toDatabase(object $notifiable): array
    {
        return FilamentNotification::make()
            ->warning()
            ->title(__('inventory.alerts.low_stock_title', ['item' => $this->variant->displayName()]))
            ->body(__('inventory.alerts.low_stock_body', [
                'sku' => $this->variant->sku,
                'available' => (float) $this->available,
                'reorder' => (float) $this->variant->reorder_point,
                'company' => $this->company->name,
            ]))
            ->getDatabaseMessage();
    }
}

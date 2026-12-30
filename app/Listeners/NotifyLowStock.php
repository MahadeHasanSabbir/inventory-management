<?php

namespace App\Listeners;

use App\Events\StockChanged;
use App\Jobs\Middleware\WithCompanyContext;
use App\Models\ProductVariant;
use App\Notifications\LowStockNotification;
use App\Support\Inventory\AlertRecipients;
use App\Support\Tenancy\CurrentCompany;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Notification;

/**
 * Alerts when a variant's available stock crosses down to its reorder point.
 * Only the crossing alerts (and only a crossing is queued), so a busy item
 * does not alert on every sale.
 */
class NotifyLowStock implements ShouldQueue
{
    public function shouldQueue(StockChanged $event): bool
    {
        return $event->crossedReorderPoint();
    }

    /**
     * @return list<object>
     */
    public function middleware(StockChanged $event): array
    {
        return [new WithCompanyContext($event->companyId)];
    }

    public function handle(StockChanged $event): void
    {
        $company = app(CurrentCompany::class)->require();
        $variant = ProductVariant::query()->with('product')->find($event->variantId);

        if ($company->isSuspended() || $variant === null) {
            return;
        }

        Notification::send(AlertRecipients::for($company), new LowStockNotification($company, $variant, $event->availableAfter));
    }
}

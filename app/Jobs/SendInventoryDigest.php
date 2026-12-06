<?php

namespace App\Jobs;

use App\Jobs\Middleware\WithCompanyContext;
use App\Models\Batch;
use App\Models\ProductVariant;
use App\Models\StockLevel;
use App\Notifications\InventoryDigestNotification;
use App\Support\Inventory\AlertRecipients;
use App\Support\Tenancy\CurrentCompany;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Notification;

/**
 * Emails one company's stock managers a list of low-stock items and batches
 * that expire within the company's alert window. Sends nothing when all is well.
 */
class SendInventoryDigest implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly int $companyId) {}

    /**
     * @return list<object>
     */
    public function middleware(): array
    {
        return [new WithCompanyContext($this->companyId)];
    }

    public function handle(CurrentCompany $current): void
    {
        $company = $current->require();
        $days = $company->expiryAlertDays();

        $lowStock = $this->lowStock();
        $expiring = $this->expiring($days);

        if ($lowStock === [] && $expiring === []) {
            return;
        }

        Notification::send(
            AlertRecipients::for($company),
            new InventoryDigestNotification($company->name, $lowStock, $expiring, $days),
        );
    }

    /**
     * @return list<array{name: array<string, string>, options: string|null, sku: string, available: string, reorder: string}>
     */
    private function lowStock(): array
    {
        return ProductVariant::query()
            ->with('product')
            ->where('is_active', true)
            ->where('reorder_point', '>', 0)
            ->whereHas('product', fn (Builder $product) => $product->where('track_stock', true)->where('is_active', true))
            ->withSum('stockLevels as available_total', 'available')
            ->whereRaw('(select coalesce(sum(stock_levels.available), 0) from stock_levels where stock_levels.product_variant_id = product_variants.id) <= product_variants.reorder_point')
            ->orderBy('sku')
            ->get()
            ->map(fn (ProductVariant $variant): array => [
                'name' => $variant->product->getTranslations('name'),
                'options' => $variant->optionsLabel(),
                'sku' => $variant->sku,
                'available' => (string) ($variant->getAttribute('available_total') ?? '0'),
                'reorder' => $variant->reorder_point,
            ])
            ->values()
            ->all();
    }

    /**
     * @return list<array{name: array<string, string>, options: string|null, sku: string, lot: string, expires_on: string, warehouse: string, on_hand: string}>
     */
    private function expiring(int $days): array
    {
        return StockLevel::query()
            ->with(['variant.product', 'batch', 'warehouse'])
            ->where('on_hand', '>', 0)
            ->whereHas('batch', fn (Builder $batch) => Batch::whereExpiringWithin($batch, $days))
            ->get()
            ->sortBy(fn (StockLevel $level): string => (string) $level->batch?->expires_on?->toDateString())
            ->map(fn (StockLevel $level): array => [
                'name' => $level->variant->product->getTranslations('name'),
                'options' => $level->variant->optionsLabel(),
                'sku' => $level->variant->sku,
                'lot' => (string) $level->batch?->lot_number,
                'expires_on' => (string) $level->batch?->expires_on?->toDateString(),
                'warehouse' => $level->warehouse->name,
                'on_hand' => $level->on_hand,
            ])
            ->values()
            ->all();
    }
}

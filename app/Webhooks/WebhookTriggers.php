<?php

namespace App\Webhooks;

use App\Enums\WebhookEvent;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\SalesOrder;
use App\Models\StockLevel;
use App\Models\WebhookEndpoint;

/**
 * What sends each webhook event:
 *
 * - stock.changed: StockService changed a variant's stock level (on hand or
 *   reserved). Taken from the level being saved, inside StockService's
 *   transaction, so all moves of one item in one transaction send one event.
 *   (The StockChanged event comes after the commit, too late to combine.)
 * - product.updated: a product or variant was added, removed, or changed in
 *   what a shop shows (name, price, SKU, barcode, options, active...)
 * - order.status_changed: a sales order moved to another status
 */
final class WebhookTriggers
{
    /**
     * Product columns a shop cares about (costs and stock settings are internal).
     */
    private const array PRODUCT_FIELDS = [
        'name', 'description', 'category_id', 'brand_id', 'unit_id', 'tax_rate_id',
        'tracking_mode', 'track_stock', 'is_active', 'image_path',
    ];

    private const array VARIANT_FIELDS = ['sku', 'barcode', 'options', 'price', 'is_active'];

    public static function register(): void
    {
        WebhookEndpoint::saved(fn () => self::dispatcher()->forgetEndpoints());
        WebhookEndpoint::deleted(fn () => self::dispatcher()->forgetEndpoints());

        StockLevel::saved(function (StockLevel $level): void {
            if (! $level->wasChanged(['on_hand', 'reserved']) && ! $level->wasRecentlyCreated) {
                return;
            }

            $variantId = $level->product_variant_id;

            self::dispatcher()->dispatch(
                WebhookEvent::StockChanged,
                'variant:'.$variantId,
                fn (): ?array => WebhookPayloads::stock($variantId),
            );
        });

        foreach (['created', 'deleted', 'restored'] as $modelEvent) {
            Product::{$modelEvent}(fn (Product $product) => self::productChanged($product->id));
            ProductVariant::{$modelEvent}(fn (ProductVariant $variant) => self::productChanged($variant->product_id));
        }

        Product::updated(function (Product $product): void {
            if ($product->wasChanged(self::PRODUCT_FIELDS)) {
                self::productChanged($product->id);
            }
        });

        ProductVariant::updated(function (ProductVariant $variant): void {
            if ($variant->wasChanged(self::VARIANT_FIELDS)) {
                self::productChanged($variant->product_id);
            }
        });

        SalesOrder::updated(function (SalesOrder $order): void {
            if (! $order->wasChanged('status')) {
                return;
            }

            // Originals are synced after "updated", so this is still the status before.
            $previous = (string) $order->getRawOriginal('status');
            $orderId = $order->id;

            self::dispatcher()->dispatch(
                WebhookEvent::OrderStatusChanged,
                'order:'.$orderId,
                fn (): ?array => WebhookPayloads::order($orderId, $previous),
            );
        });
    }

    private static function productChanged(int $productId): void
    {
        self::dispatcher()->dispatch(
            WebhookEvent::ProductUpdated,
            'product:'.$productId,
            fn (): ?array => WebhookPayloads::product($productId),
        );
    }

    private static function dispatcher(): WebhookDispatcher
    {
        return app(WebhookDispatcher::class);
    }
}

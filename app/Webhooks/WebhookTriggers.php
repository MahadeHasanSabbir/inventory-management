<?php

namespace App\Webhooks;

use App\Enums\WebhookEvent;
use App\Models\Category;
use App\Models\DeliveryZone;
use App\Models\ImageRendition;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\SalesOrder;
use App\Models\SalesOrderDelivery;
use App\Models\ShopBanner;
use App\Models\ShopPage;
use App\Models\StockLevel;
use App\Models\Storefront;
use App\Models\WebhookEndpoint;
use App\Support\Tenancy\CurrentCompany;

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
 * - order.delivery_changed: an online shop order's delivery status or tracking
 *   changed
 * - shop.updated: the online shop's settings, banners, delivery areas, pages
 *   or categories changed
 */
final class WebhookTriggers
{
    /**
     * Product columns a shop cares about (costs and stock settings are internal).
     */
    private const array PRODUCT_FIELDS = [
        'name', 'description', 'category_id', 'brand_id', 'unit_id', 'tax_rate_id',
        'tracking_mode', 'track_stock', 'is_active', 'image_path',
        'slug', 'is_online', 'is_featured', 'gallery', 'specifications', 'meta_title', 'meta_description',
    ];

    private const array VARIANT_FIELDS = ['sku', 'barcode', 'options', 'price', 'compare_at_price', 'is_active'];

    /**
     * What a shop should read again when one of these changes.
     */
    private const array SHOP_AREAS = [
        Storefront::class => ['shop'],
        ShopBanner::class => ['shop'],
        DeliveryZone::class => ['shop'],
        // Pages are in the shop's menu too.
        ShopPage::class => ['shop', 'pages'],
        Category::class => ['categories'],
    ];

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

        // The smaller copies of a picture were made: its address in the shop's pages changes.
        ImageRendition::created(function (ImageRendition $rendition): void {
            $company = app(CurrentCompany::class)->require();

            if (self::dispatcher()->wanted(WebhookEvent::ProductUpdated, $company)) {
                Product::query()->usingImage($rendition->path)->pluck('id')->each(fn (int $id) => self::productChanged($id));
            }

            if (self::dispatcher()->wanted(WebhookEvent::ShopUpdated, $company)) {
                foreach (self::SHOP_AREAS as $model => $areas) {
                    if (method_exists($model, 'scopeUsingImage') && $model::query()->usingImage($rendition->path)->exists()) {
                        self::shopChanged($areas);
                    }
                }
            }
        });

        foreach (self::SHOP_AREAS as $model => $areas) {
            foreach (['created', 'updated', 'deleted'] as $modelEvent) {
                $model::{$modelEvent}(fn () => self::shopChanged($areas));
            }
        }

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

        SalesOrderDelivery::updated(function (SalesOrderDelivery $delivery): void {
            if ($delivery->wasChanged(SalesOrderDelivery::TRACKED)) {
                $orderId = $delivery->sales_order_id;

                self::dispatcher()->dispatch(
                    WebhookEvent::OrderDeliveryChanged,
                    'delivery:'.$orderId,
                    fn (): ?array => WebhookPayloads::delivery($orderId),
                );
            }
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

    /**
     * @param  list<string>  $areas  some of: shop, categories, pages
     */
    public static function shopChanged(array $areas): void
    {
        self::dispatcher()->dispatch(
            WebhookEvent::ShopUpdated,
            'shop:'.implode(',', $areas),
            fn (): array => ['areas' => $areas],
        );
    }

    private static function dispatcher(): WebhookDispatcher
    {
        return app(WebhookDispatcher::class);
    }
}

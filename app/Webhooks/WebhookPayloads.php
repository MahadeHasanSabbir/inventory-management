<?php

namespace App\Webhooks;

use App\Http\Api\AvailabilityData;
use App\Http\Api\Shop\OrderData;
use App\Http\Resources\V1\ProductResource;
use App\Http\Resources\V1\SalesOrderResource;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\SalesOrder;
use Illuminate\Http\Request;

/**
 * The "data" of each webhook event, in the same shapes as the API's responses.
 * Built when the event is sent, from the state after the change committed.
 */
final class WebhookPayloads
{
    /**
     * stock.changed: the variant's sellable stock now, in total and per active warehouse.
     *
     * @return array<string, mixed>|null
     */
    public static function stock(int $variantId): ?array
    {
        $variant = ProductVariant::query()->withTrashed()->with('product')->find($variantId);

        if ($variant === null) {
            return null;
        }

        $availability = AvailabilityData::for([$variant->id]);

        return [
            'variant_id' => $variant->id,
            'product_id' => $variant->product_id,
            'sku' => $variant->sku,
            'track_stock' => $variant->product->track_stock,
            'availability' => $availability->forVariant($variant->id),
        ];
    }

    /**
     * product.updated: the product with its variants (prices in the base
     * currency) and every translation; `deleted` once it is removed.
     *
     * @return array<string, mixed>|null
     */
    public static function product(int $productId): ?array
    {
        $product = Product::query()->withTrashed()->with(['brand', 'unit', 'taxRate', 'variants'])->find($productId);

        if ($product === null) {
            return null;
        }

        return [
            'product' => (new ProductResource($product))->resolve(Request::create('/', 'GET', ['include' => 'translations'])),
            'deleted' => $product->trashed(),
        ];
    }

    /**
     * order.status_changed: the order as GET /orders/{id} returns it, and the status before.
     *
     * @return array<string, mixed>|null
     */
    public static function order(int $orderId, string $previousStatus): ?array
    {
        $order = SalesOrder::query()->with(['customer', 'warehouse', 'items.variant.product'])->find($orderId);

        if ($order === null || $order->status->value === $previousStatus) {
            return null;
        }

        return [
            'order' => (new SalesOrderResource($order))->resolve(new Request),
            'previous_status' => $previousStatus,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function delivery(int $orderId): ?array
    {
        $order = SalesOrder::query()->with('delivery')->find($orderId);

        return $order?->delivery === null ? null : [
            'order_id' => $order->id,
            'number' => $order->number,
            'delivery' => OrderData::delivery($order->delivery),
        ];
    }
}

<?php

namespace App\Services\Shop;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\SalesOrderItem;
use App\Models\Storefront;
use App\Support\Localization\Locales;
use Brick\Money\Money;

/**
 * Delivery is charged as an order line of an unstocked "Delivery" item, so
 * invoices, returns and reports need nothing special. The item is made with
 * the first charge, and is not in the shop.
 */
final class DeliveryCharge
{
    private const string SKU = 'DELIVERY';

    /**
     * The line for a charge, or null when delivery is free. Call in a transaction.
     */
    public function line(Money $charge): ?SalesOrderItem
    {
        return $charge->isZero() ? null : new SalesOrderItem([
            'product_variant_id' => $this->variant()->id,
            'quantity' => '1',
            'unit_price' => (string) $charge->getAmount(),
        ]);
    }

    private function variant(): ProductVariant
    {
        $id = Storefront::current()?->delivery_variant_id;
        $variant = $id === null ? null : ProductVariant::withTrashed()->with('product')->find($id);

        if ($variant?->isSellable()) {
            return $variant;
        }

        // One at a time, or two first orders would make two items.
        $shop = Storefront::query()->lockForUpdate()->firstOrFail();
        $variant = ProductVariant::withTrashed()->with('product')->lockForUpdate()->find($shop->delivery_variant_id);

        if ($variant === null) {
            $variant = $this->create();
            $shop->forceFill(['delivery_variant_id' => $variant->id])->save();
        } elseif (! $variant->isSellable()) {
            // Deleted or switched off among the products: orders can't do without it.
            $variant->product->forceFill(['deleted_at' => null, 'is_active' => true])->save();
            $variant->forceFill(['deleted_at' => null, 'is_active' => true])->save();
        }

        return $variant;
    }

    private function create(): ProductVariant
    {
        $product = Product::query()->create([
            'name' => array_map(fn (string $locale): string => __('shop.delivery_item', locale: $locale), array_combine($locales = array_keys(Locales::options()), $locales)),
            'track_stock' => false,
            'is_online' => false,
        ]);

        $sku = self::SKU;

        for ($i = 2; ProductVariant::withTrashed()->where('sku', $sku)->exists(); $i++) {
            $sku = self::SKU.'-'.$i;
        }

        return $product->variants()->create(['sku' => $sku, 'price' => '0']);
    }
}

<?php

namespace App\Http\Api\Shop;

use App\Http\Api\MoneyData;
use App\Services\Shop\Quote;
use App\Services\Shop\QuoteLine;
use App\Support\Images\ResponsiveImages;
use App\Support\Inventory\Quantity;

/**
 * A priced cart as the shop API writes it (docs/shop-api).
 */
final class QuoteData
{
    public function __construct(private readonly ResponsiveImages $images) {}

    /**
     * @return array<string, mixed>
     */
    public function of(Quote $quote): array
    {
        $this->images->load(array_map(fn (QuoteLine $line): ?string => $line->variant?->product->images()[0] ?? null, $quote->lines));

        return [
            'ok' => $quote->ok(),
            'lines' => array_map($this->line(...), $quote->lines),
            'subtotal' => MoneyData::of($quote->subtotal),
            'discount' => MoneyData::of($quote->discount),
            'delivery' => MoneyData::of($quote->delivery),
            'tax_included' => MoneyData::of($quote->taxIncluded),
            'total' => MoneyData::of($quote->total),
            'coupon' => $quote->couponCode === null ? null : [
                'code' => $quote->couponCode,
                'ok' => $quote->couponProblem === null,
                'reason' => $quote->couponProblem?->reason,
                'message' => $quote->couponProblem?->getMessage(),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function line(QuoteLine $line): array
    {
        $product = $line->variant?->product;

        return [
            'variant_id' => $line->variantId,
            'product_slug' => $product?->slug,
            'name' => $line->variant?->displayName(),
            'image' => $product === null ? null : $this->images->data($product->images()[0] ?? null, $product->name),
            'quantity' => (string) $line->quantity->toScale(Quantity::SCALE),
            'unit_price' => MoneyData::of($line->unitPrice),
            'line_total' => MoneyData::of($line->total),
            'ok' => $line->problem === null,
            'reason' => $line->problem,
            'available' => $line->available === null ? null : (string) $line->available,
        ];
    }
}

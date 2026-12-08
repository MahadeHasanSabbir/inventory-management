<?php

namespace App\Support\Inventory;

use App\Models\ProductVariant;
use App\Models\SerialNumber;

/**
 * What a scanned or typed code stands for: an item by barcode or SKU, or
 * one unit of a serial-tracked item by its serial number.
 */
final readonly class ScannedCode
{
    private function __construct(
        public ProductVariant $variant,
        public ?SerialNumber $serial = null,
    ) {}

    /**
     * Null when nothing in the current company matches.
     */
    public static function find(string $code): ?self
    {
        $code = trim($code);

        if ($code === '') {
            return null;
        }

        $variant = ProductVariant::query()->with('product')
            ->where(fn ($query) => $query->where('barcode', $code)->orWhere('sku', $code))
            ->first();

        if ($variant !== null) {
            return new self($variant);
        }

        $serial = SerialNumber::query()->with('variant.product')->where('serial', SerialNumber::normalise($code))->first();

        return $serial === null ? null : new self($serial->variant, $serial);
    }
}

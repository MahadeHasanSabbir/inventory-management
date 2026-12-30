<?php

namespace App\Support\Barcodes;

use App\Models\ProductVariant;

/**
 * Generates in-store EAN-13 codes for products without a manufacturer barcode.
 *
 * Prefix 2 is GS1's restricted-circulation range: never assigned to a real
 * product, so these codes cannot clash with anything on the shelf.
 */
final class InternalBarcode
{
    public static function generate(): string
    {
        do {
            $body = '2'.str_pad((string) random_int(0, 99_999_999_999), 11, '0', STR_PAD_LEFT);
            $code = $body.Gtin::checkDigit($body);
        } while (ProductVariant::withTrashed()->where('barcode', $code)->exists());

        return $code;
    }
}

<?php

namespace App\Support\Barcodes;

use Picqer\Barcode\BarcodeGenerator;
use Picqer\Barcode\BarcodeGeneratorSVG;

/**
 * Draws a barcode as SVG: the matching GTIN symbology for valid GTINs,
 * Code 128 for anything else.
 */
final class BarcodeRenderer
{
    public static function type(string $code): string
    {
        if (! Gtin::isValid($code)) {
            return BarcodeGenerator::TYPE_CODE_128;
        }

        return match (strlen($code)) {
            8 => BarcodeGenerator::TYPE_EAN_8,
            12 => BarcodeGenerator::TYPE_UPC_A,
            13 => BarcodeGenerator::TYPE_EAN_13,
            default => BarcodeGenerator::TYPE_CODE_128,
        };
    }

    public static function svg(string $code, float $widthFactor = 2, float $height = 40): string
    {
        return (new BarcodeGeneratorSVG)->getBarcode($code, self::type($code), $widthFactor, $height);
    }

    public static function dataUri(string $code, float $widthFactor = 2, float $height = 40): string
    {
        return 'data:image/svg+xml;base64,'.base64_encode(self::svg($code, $widthFactor, $height));
    }
}

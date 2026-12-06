<?php

namespace App\Support\Barcodes;

/**
 * GTIN (EAN-8, UPC-A, EAN-13, GTIN-14) check digits.
 */
final class Gtin
{
    public const array LENGTHS = [8, 12, 13, 14];

    public static function looksLikeGtin(string $code): bool
    {
        return ctype_digit($code) && in_array(strlen($code), self::LENGTHS, true);
    }

    public static function isValid(string $code): bool
    {
        return self::looksLikeGtin($code)
            && self::checkDigit(substr($code, 0, -1)) === (int) substr($code, -1);
    }

    /**
     * Check digit for the code without its last digit.
     */
    public static function checkDigit(string $body): int
    {
        $sum = 0;
        $digits = array_reverse(str_split($body));

        foreach ($digits as $i => $digit) {
            // From the right, the digit next to the check digit is weighted 3.
            $sum += (int) $digit * ($i % 2 === 0 ? 3 : 1);
        }

        return (10 - $sum % 10) % 10;
    }
}

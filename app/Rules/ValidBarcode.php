<?php

namespace App\Rules;

use App\Support\Barcodes\Gtin;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * A barcode the label printer and scanners can handle: printable ASCII
 * (Code 128), and a correct check digit when it is shaped like a GTIN.
 */
final class ValidBarcode implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || preg_match('/^[\x21-\x7E]{1,64}$/', $value) !== 1) {
            $fail(__('catalog.validation.barcode_characters'));

            return;
        }

        if (Gtin::looksLikeGtin($value) && ! Gtin::isValid($value)) {
            $fail(__('catalog.validation.barcode_check_digit'));
        }
    }
}

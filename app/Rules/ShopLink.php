<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Where a banner leads: a path within the shop ("/category/tea") or an https address.
 */
class ShopLink implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        // Browsers read "//host" and "/\host" as another site.
        $ok = is_string($value) && preg_match('/[\s\x00-\x1f\\\\]/', $value) !== 1
            && (preg_match('#^/(?!/)#', $value) === 1
                || (str_starts_with($value, 'https://') && filter_var($value, FILTER_VALIDATE_URL) !== false));

        if (! $ok) {
            $fail(__('shop.validation.link'));
        }
    }
}

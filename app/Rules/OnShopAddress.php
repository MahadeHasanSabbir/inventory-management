<?php

namespace App\Rules;

use App\Models\Storefront;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * A page of the company's own shop, so that a payment can't send its visitor
 * anywhere else.
 */
class OnShopAddress implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $shop = Storefront::current()?->url;

        // The address itself, then a path of plain characters: nothing two URL readers could understand differently.
        if (! is_string($value) || blank($shop) || preg_match('#^'.preg_quote(rtrim((string) $shop, '/'), '#').'(/[A-Za-z0-9/_.~-]*)?$#Di', $value) !== 1) {
            $fail(__('shop.validation.return_url'));
        }
    }
}

<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Where the online shop runs: https://host, nothing after it. Plain http only
 * for a shop on this computer.
 */
class ShopAddress implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $host = '[a-z0-9]([a-z0-9.-]*[a-z0-9])?';

        if (! is_string($value) || preg_match("#^(https://{$host}|http://(localhost|127\.0\.0\.1))(:\d{1,5})?$#i", $value) !== 1) {
            $fail(__('shop.validation.address'));
        }
    }
}

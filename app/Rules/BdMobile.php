<?php

namespace App\Rules;

use App\Support\Shop\BdPhone;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class BdMobile implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || BdPhone::normalise($value) === null) {
            $fail(__('shop.validation.phone'));
        }
    }
}

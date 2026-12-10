<?php

namespace App\Rules;

use App\Support\Localization\Regions;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * An ISO 4217 currency code (any case).
 */
final class IsoCurrency implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! Regions::isCurrency(strtoupper($value))) {
            $fail(__('api.errors.unknown_currency', ['currency' => is_scalar($value) ? strtoupper((string) $value) : '']));
        }
    }
}

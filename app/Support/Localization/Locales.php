<?php

namespace App\Support\Localization;

final class Locales
{
    /**
     * @return array<string, string> code => native name
     */
    public static function options(): array
    {
        return config('app.supported_locales', ['en' => 'English']);
    }

    public static function isSupported(?string $locale): bool
    {
        return $locale !== null && array_key_exists($locale, self::options());
    }

    /**
     * First supported locale from the candidates, else the app default.
     */
    public static function resolve(?string ...$candidates): string
    {
        foreach ($candidates as $candidate) {
            if (self::isSupported($candidate)) {
                return $candidate;
            }
        }

        return config('app.locale');
    }
}

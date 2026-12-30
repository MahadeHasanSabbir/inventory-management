<?php

namespace App\Support\Shop;

/**
 * Bangladeshi mobile numbers. People write one number in many ways
 * (01711-000000, +880 1711 000000, ০১৭১১০০০০০০); it is stored and compared as
 * +8801711000000.
 */
final class BdPhone
{
    private const array BANGLA_DIGITS = ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9'];

    /**
     * Null when it is not one.
     */
    public static function normalise(string $phone): ?string
    {
        $digits = preg_replace('/[\s().-]+/', '', strtr($phone, self::BANGLA_DIGITS));

        return preg_match('/^(?:(?:\+|00)?88)?(01[3-9]\d{8})$/', (string) $digits, $match) === 1 ? '+88'.$match[1] : null;
    }
}

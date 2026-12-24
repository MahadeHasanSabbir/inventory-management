<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * An address to block, or a range as "address/bits". Refuses ranges so wide
 * they would shut out whole countries, and the address of whoever is asking.
 */
final class IpOrRange implements ValidationRule
{
    private const int WIDEST_IPV4 = 16;

    private const int WIDEST_IPV6 = 32;

    public function __construct(private readonly ?string $ownIp = null) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        [$ip, $bits] = [...explode('/', is_string($value) ? trim($value) : '', 2), null];
        $isIpv6 = filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false;

        if (filter_var($ip, FILTER_VALIDATE_IP) === false || ($bits !== null && (! ctype_digit($bits) || (int) $bits > ($isIpv6 ? 128 : 32)))) {
            $fail(__('security.blocked_ips.errors.invalid'));

            return;
        }

        $widest = $isIpv6 ? self::WIDEST_IPV6 : self::WIDEST_IPV4;

        if ($bits !== null && (int) $bits < $widest) {
            $fail(__('security.blocked_ips.errors.too_wide', ['bits' => $widest]));
        } elseif ($this->ownIp !== null && IpUtils::checkIp($this->ownIp, trim($value))) {
            $fail(__('security.blocked_ips.errors.own'));
        }
    }
}

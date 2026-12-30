<?php

namespace App\Http\Api;

use App\Support\Localization\Regions;
use App\Support\Money\CurrencyConverter;
use Brick\Math\BigDecimal;
use Brick\Money\Money;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * The currency catalog prices are shown in (?currency=), converted from the
 * company's base currency at today's rate. The rate is looked up once per
 * request, not once per price.
 */
final readonly class DisplayCurrency
{
    private const string ATTRIBUTE = 'api.display_currency';

    private function __construct(public string $currency, private BigDecimal $rate) {}

    /**
     * Read ?currency= (default: the base currency) and remember it for the request's resources.
     *
     * @throws ValidationException for an unknown currency
     */
    public static function resolve(Request $request): self
    {
        $converter = app(CurrencyConverter::class);
        $requested = $request->query('currency');
        $currency = is_string($requested) && $requested !== '' ? strtoupper($requested) : $converter->baseCurrency();

        if (! Regions::isCurrency($currency)) {
            throw ValidationException::withMessages(['currency' => __('api.errors.unknown_currency', ['currency' => $currency])]);
        }

        $display = new self($currency, $converter->rate($currency));
        $request->attributes->set(self::ATTRIBUTE, $display);

        return $display;
    }

    /**
     * The one resolved for this request, if any.
     */
    public static function of(Request $request): ?self
    {
        $display = $request->attributes->get(self::ATTRIBUTE);

        return $display instanceof self ? $display : null;
    }

    /**
     * A base-currency amount in the display currency.
     */
    public function convert(Money $base): Money
    {
        return app(CurrencyConverter::class)->fromBase($base, $this->currency, rate: $this->rate);
    }
}

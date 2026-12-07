<?php

namespace App\Support\Money;

use App\Models\Company;
use App\Support\Tenancy\CurrentCompany;
use Brick\Math\BigDecimal;
use Brick\Money\Money;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Contracts\Database\Eloquent\SerializesCastableAttributes;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use LogicException;

/**
 * Integer minor units in the database, Brick Money in PHP.
 *
 *   'price' => MoneyCast::class                  the company's base currency
 *   'total' => MoneyCast::class.':currency'      the currency in that attribute (set it first)
 *
 * Accepts a Money in the same currency, or a major-unit amount such as "12.50".
 * An amount with more decimals than the currency allows is rejected, never rounded.
 * Serialises (toArray, forms) as a major-unit string, e.g. "12.50".
 *
 * @implements CastsAttributes<Money|null, mixed>
 */
final class MoneyCast implements CastsAttributes, SerializesCastableAttributes
{
    public const string BASE = 'base';

    /**
     * Money is immutable, and a cached value would keep its old currency
     * after the model's currency attribute changes.
     */
    public bool $withoutObjectCaching = true;

    public function __construct(private readonly string $currencyFrom = self::BASE) {}

    public function get(Model $model, string $key, mixed $value, array $attributes): ?Money
    {
        if ($value === null) {
            return null;
        }

        return Money::ofMinor((int) $value, $this->currency($model, $attributes));
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        $currency = $this->currency($model, $attributes);

        if ($value instanceof Money) {
            if ($value->getCurrency()->getCurrencyCode() !== $currency) {
                throw new InvalidArgumentException(sprintf(
                    'Cannot store %s in [%s], which holds %s.', $value->getCurrency()->getCurrencyCode(), $key, $currency
                ));
            }

            return $value->getMinorAmount()->toInt();
        }

        if (! is_int($value) && ! is_string($value)) {
            throw new InvalidArgumentException("[{$key}] expects a Money or a numeric string, got ".get_debug_type($value).'.');
        }

        return Money::of(BigDecimal::of(trim((string) $value)), $currency)->getMinorAmount()->toInt();
    }

    public function serialize(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return $value instanceof Money ? (string) $value->getAmount() : null;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function currency(Model $model, array $attributes): string
    {
        if ($this->currencyFrom !== self::BASE) {
            $code = $attributes[$this->currencyFrom] ?? null;

            return is_string($code) && $code !== ''
                ? $code
                : throw new LogicException("Set [{$this->currencyFrom}] on ".$model::class.' before its money attributes.');
        }

        return self::baseCurrencyOf($model);
    }

    /**
     * The base currency of the company a tenant model belongs to (or will belong to).
     */
    public static function baseCurrencyOf(Model $model): string
    {
        $current = app(CurrentCompany::class);
        $companyId = $model->getAttribute('company_id');

        if ($companyId === null || (int) $companyId === $current->id()) {
            return $current->require()->base_currency;
        }

        /** @var Company $company */
        $company = $model->getRelationValue('company');

        return $company->base_currency;
    }
}

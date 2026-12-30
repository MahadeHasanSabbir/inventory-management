<?php

namespace App\Http\Requests\Api\Shop;

use App\Support\Money\CurrencyConverter;
use App\Support\Money\MoneyFormatter;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The query string of GET /shop/products. Unknown parameters are ignored.
 * (Query parameters: Scribe reads these words. They are documented on the controller.)
 */
class ListProductsRequest extends FormRequest
{
    public const array SORTS = ['newest', 'price', '-price', 'name'];

    /**
     * @return array<string, mixed>
     */
    public function rules(CurrencyConverter $converter): array
    {
        $decimals = MoneyFormatter::scale($converter->baseCurrency());

        return [
            'filter' => ['nullable', 'array'],
            'filter.search' => ['nullable', 'string', 'max:100'],
            'filter.category' => ['nullable', 'string', 'max:160'],
            'filter.brand' => ['nullable', 'string', 'regex:/^\d{1,18}(,\d{1,18}){0,99}$/'],
            'filter.ids' => ['nullable', 'string', 'regex:/^\d{1,18}(,\d{1,18}){0,99}$/'],
            'filter.price_min' => ['nullable', 'numeric', 'between:0,9999999999', "decimal:0,{$decimals}"],
            'filter.price_max' => ['nullable', 'numeric', 'between:0,9999999999', "decimal:0,{$decimals}"],
            'filter.in_stock' => ['nullable', 'in:0,1'],
            'filter.featured' => ['nullable', 'in:0,1'],
            'filter.on_sale' => ['nullable', 'in:0,1'],
            'filter.updated_since' => ['nullable', 'date'],
            'filter.option' => ['nullable', 'array', 'max:10', $this->optionNames(...)],
            'filter.option.*' => ['required', 'string', 'max:500'],
            'sort' => ['nullable', 'in:'.implode(',', self::SORTS)],
            'include' => ['nullable', 'in:details'],
            'page' => ['nullable', 'integer', 'between:1,100000'],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
        ];
    }

    /**
     * Option names end up in a JSON path, so they must be text.
     */
    private function optionNames(string $attribute, mixed $options, Closure $fail): void
    {
        foreach (array_keys((array) $options) as $name) {
            if (! mb_check_encoding((string) $name, 'UTF-8') || mb_strlen((string) $name) > 100) {
                $fail('validation.string')->translate();
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function validationData(): array
    {
        return $this->query();
    }

    /**
     * @return array<string, mixed>
     */
    public function filters(): array
    {
        return $this->validated('filter') ?? [];
    }
}

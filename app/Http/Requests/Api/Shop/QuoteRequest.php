<?php

namespace App\Http\Requests\Api\Shop;

use App\Http\Api\ApiExamples;
use App\Http\Requests\Api\V1\Concerns\KeepsLineOrder;
use App\Rules\BdMobile;
use App\Services\Shop\Quote;
use App\Services\Shop\ShopQuotes;
use App\Support\Shop\BdPhone;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A cart to price.
 */
class QuoteRequest extends FormRequest
{
    use KeepsLineOrder;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'items' => ['required', 'array', 'list', 'min:1', 'max:100'],
            'items.*.variant_id' => ['required', 'integer', 'min:1', 'distinct'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0', 'max:'.ShopQuotes::MAX_QUANTITY, 'decimal:0,3'],
            'zone_id' => ['nullable', 'integer'],
            'coupon' => ['nullable', 'string', 'max:30'],
            'phone' => ['nullable', 'string', new BdMobile],
        ];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function bodyParameters(): array
    {
        return [
            'items' => ['description' => 'The cart: 1 to 100 lines, a variant once.'],
            'items.*.variant_id' => ['description' => 'Variant id.', 'example' => ApiExamples::SHOP_VARIANT_ID],
            'items.*.quantity' => ['description' => 'Up to '.ShopQuotes::MAX_QUANTITY.'. Whole, unless the product’s `unit.allows_decimal` is true.', 'example' => '2'],
            'zone_id' => ['description' => 'Delivery area; `delivery` stays null without it.', 'example' => ApiExamples::SHOP_ZONE_ID],
            'coupon' => ['description' => 'Coupon code.', 'example' => ApiExamples::SHOP_COUPON],
            'phone' => ['description' => 'Bangladeshi mobile number, to check a coupon’s limit per customer.', 'example' => ApiExamples::SHOP_PHONE],
        ];
    }

    public function quote(ShopQuotes $quotes): Quote
    {
        $data = $this->validated();

        return $quotes->make(
            self::inSentOrder($data['items']),
            isset($data['zone_id']) ? (int) $data['zone_id'] : null,
            $data['coupon'] ?? null,
            isset($data['phone']) ? BdPhone::normalise($data['phone']) : null,
        );
    }
}

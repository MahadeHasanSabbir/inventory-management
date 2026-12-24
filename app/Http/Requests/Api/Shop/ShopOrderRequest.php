<?php

namespace App\Http\Requests\Api\Shop;

use App\Enums\ShopPaymentMethod;
use App\Http\Api\ApiExamples;
use App\Rules\BdMobile;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;

/**
 * An order from the online shop: a cart to price, and who and where it goes to.
 */
class ShopOrderRequest extends QuoteRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        // One line, so a name can't bring its own.
        $line = fn (int $max): array => ['required', 'string', "max:{$max}", 'not_regex:/\p{Cc}/u'];

        return [
            ...Arr::except(parent::rules(), ['phone']),
            'zone_id' => ['required', 'integer'],
            'payment_method' => ['required', Rule::enum(ShopPaymentMethod::class)],
            'customer' => ['required', 'array'],
            'customer.name' => $line(120),
            'customer.phone' => ['required', 'string', new BdMobile],
            'customer.email' => ['nullable', 'string', 'email', 'max:255'],
            'address' => ['required', 'array'],
            'address.line' => ['required', 'string', 'max:255'],
            'address.area' => $line(100),
            'address.city' => $line(100),
            'note' => ['nullable', 'string', 'max:1000'],
            'expected_total' => ['required', 'numeric', 'min:0', 'max:99999999999', 'decimal:0,3'],
            'source' => ['required', Rule::in(['web', 'agent'])],
        ];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function bodyParameters(): array
    {
        return [
            ...Arr::except(parent::bodyParameters(), ['phone']),
            'zone_id' => ['description' => 'Delivery area.', 'example' => ApiExamples::SHOP_ZONE_ID],
            'payment_method' => ['description' => '`cod` (cash on delivery) or `sslcommerz` (waits 45 minutes for the payment).', 'example' => 'cod'],
            'customer' => ['description' => 'Who ordered.'],
            'customer.name' => ['description' => 'One line.', 'example' => 'Rahim Uddin'],
            'customer.phone' => ['description' => 'Bangladeshi mobile number, in any usual way of writing it. Tracking asks for it.', 'example' => ApiExamples::SHOP_PHONE],
            'customer.email' => ['description' => 'For the payment receipt.', 'example' => 'rahim@example.com'],
            'address' => ['description' => 'Where it goes.'],
            'address.line' => ['description' => 'House and road.', 'example' => 'House 12, Road 5'],
            'address.area' => ['description' => 'Area or thana.', 'example' => 'Dhanmondi'],
            'address.city' => ['description' => 'City or district.', 'example' => 'Dhaka'],
            'note' => ['description' => 'For the shop’s staff.', 'example' => 'Call before coming'],
            'expected_total' => ['description' => 'The `total.amount` the customer saw. Nothing is ordered if it is another by now (`price_changed`).', 'example' => ApiExamples::SHOP_TOTAL],
            'source' => ['description' => '`web`, or `agent` when an AI agent prepared the cart.', 'example' => 'web'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function order(): array
    {
        $data = $this->validated();

        return [
            ...$data,
            'items' => self::inSentOrder($data['items']),
            'expected_total' => (string) $data['expected_total'],
        ];
    }
}

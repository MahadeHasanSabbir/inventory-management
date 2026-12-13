<?php

namespace App\Http\Requests\Api\V1;

use App\Http\Api\ApiExamples;
use App\Http\Requests\Api\V1\Concerns\KeepsLineOrder;
use App\Rules\IsoCurrency;
use Illuminate\Foundation\Http\FormRequest;

class StoreOrderRequest extends FormRequest
{
    use KeepsLineOrder;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'external_ref' => ['nullable', 'string', 'max:100'],
            'customer_id' => ['nullable', 'integer', 'prohibits:customer_code'],
            'customer_code' => ['nullable', 'string', 'max:30'],
            'warehouse_id' => ['nullable', 'integer'],
            'currency' => ['nullable', 'string', 'size:3', new IsoCurrency],
            'customer_reference' => ['nullable', 'string', 'max:60'],
            'note' => ['nullable', 'string', 'max:2000'],
            'items' => ['required', 'array', 'list', 'min:1', 'max:200'],
            'items.*.variant_id' => ['nullable', 'required_without:items.*.sku', 'integer'],
            'items.*.sku' => ['nullable', 'required_without:items.*.variant_id', 'string', 'max:100'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0', 'decimal:0,3'],
            'items.*.unit_price' => ['nullable', 'numeric', 'min:0', 'decimal:0,6'],
            'items.*.discount_rate' => ['nullable', 'numeric', 'between:0,100', 'decimal:0,4'],
        ];
    }

    /**
     * The validated order, its lines in the order sent.
     *
     * @return array{items: list<array{variant_id?: int|null, sku?: string|null, quantity: int|float|string, unit_price?: int|float|string|null, discount_rate?: int|float|string|null}>}
     */
    public function order(): array
    {
        $data = $this->validated();
        $data['items'] = self::inSentOrder($data['items']);

        /** @var array{items: list<array{variant_id?: int|null, sku?: string|null, quantity: int|float|string, unit_price?: int|float|string|null, discount_rate?: int|float|string|null}>} $data */
        return $data;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function bodyParameters(): array
    {
        return [
            'external_ref' => ['description' => "The order's id in your shop. Returned on the order and in webhooks.", 'example' => ApiExamples::ORDER['external_ref']],
            'customer_id' => ['description' => 'An existing customer id. Leave out both customer fields for a guest order.', 'example' => 'No-example'],
            'customer_code' => ['description' => 'Or the customer code given when upserting the customer.', 'example' => ApiExamples::ORDER['customer_code']],
            'warehouse_id' => ['description' => 'Where the order ships from; the default warehouse when left out.', 'example' => 'No-example'],
            'currency' => ['description' => "ISO code of the order's currency; the customer's, else the base currency, when left out. Converted at today's rate.", 'example' => ApiExamples::ORDER['currency']],
            'customer_reference' => ['description' => "The customer's own reference, e.g. their purchase order number.", 'example' => 'No-example'],
            'note' => ['description' => 'A note for staff.', 'example' => ApiExamples::ORDER['note']],
            'items' => ['description' => 'Order lines, each naming a variant by `variant_id` or `sku`.'],
            'items.*.variant_id' => ['description' => 'Variant id (or give `sku`).', 'example' => ApiExamples::VARIANT_ID],
            'items.*.sku' => ['description' => 'Variant SKU (or give `variant_id`).', 'example' => 'No-example'],
            'items.*.quantity' => ['description' => 'Up to 3 decimals; whole numbers for items sold in whole units.', 'example' => ApiExamples::ORDER['items'][0]['quantity']],
            'items.*.unit_price' => ['description' => "Price per unit before tax, in the order's currency. Defaults to the catalog price.", 'example' => ApiExamples::ORDER['items'][0]['unit_price']],
            'items.*.discount_rate' => ['description' => 'Discount in percent.', 'example' => ApiExamples::ORDER['items'][0]['discount_rate']],
        ];
    }
}

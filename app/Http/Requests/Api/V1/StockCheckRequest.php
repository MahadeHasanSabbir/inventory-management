<?php

namespace App\Http\Requests\Api\V1;

use App\Http\Api\ApiExamples;
use App\Http\Requests\Api\V1\Concerns\KeepsLineOrder;
use Illuminate\Foundation\Http\FormRequest;

class StockCheckRequest extends FormRequest
{
    use KeepsLineOrder;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'warehouse_id' => ['nullable', 'integer'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.variant_id' => ['required_without:items.*.sku', 'integer'],
            'items.*.sku' => ['required_without:items.*.variant_id', 'string', 'max:100'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0', 'decimal:0,3'],
        ];
    }

    /**
     * The cart lines, in the order sent.
     *
     * @return list<array{variant_id?: int|string, sku?: string, quantity: int|float|string}>
     */
    public function lines(): array
    {
        /** @var list<array{variant_id?: int|string, sku?: string, quantity: int|float|string}> */
        return self::inSentOrder((array) $this->validated('items'));
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function bodyParameters(): array
    {
        return [
            'warehouse_id' => ['description' => 'Warehouse to check; the default warehouse when left out.', 'example' => ApiExamples::WAREHOUSE_ID],
            'items' => ['description' => 'Cart lines, each naming a variant by `variant_id` or `sku`.'],
            'items.*.variant_id' => ['description' => 'Variant id (or give `sku`).', 'example' => ApiExamples::VARIANT_ID],
            'items.*.sku' => ['description' => 'Variant SKU (or give `variant_id`).', 'example' => 'No-example'],
            'items.*.quantity' => ['description' => 'Quantity wanted, up to 3 decimals.', 'example' => ApiExamples::ORDER['items'][0]['quantity']],
        ];
    }
}

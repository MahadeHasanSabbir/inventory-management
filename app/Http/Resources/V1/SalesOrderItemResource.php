<?php

namespace App\Http\Resources\V1;

use App\Http\Api\MoneyData;
use App\Models\SalesOrderItem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin SalesOrderItem
 */
class SalesOrderItemResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'variant_id' => $this->product_variant_id,
            'sku' => $this->variant->sku,
            'name' => $this->variant->displayName(),
            'quantity' => $this->quantity,
            'returned_quantity' => $this->returned_quantity,
            // Up to 6 decimals, in the order's currency.
            'unit_price' => $this->unit_price,
            'discount_rate' => $this->discount_rate,
            'tax_rate' => $this->tax_rate,
            // After discount, before tax.
            'line_total' => MoneyData::of($this->lineTotal()),
        ];
    }
}

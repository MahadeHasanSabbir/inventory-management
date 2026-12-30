<?php

namespace App\Http\Resources\V1;

use App\Http\Api\MoneyData;
use App\Models\SalesOrder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin SalesOrder
 */
class SalesOrderResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'number' => $this->number,
            'external_ref' => $this->external_ref,
            'channel' => $this->channel->value,
            'status' => $this->status->value,
            'payment_status' => $this->payment_status->value,
            'ordered_on' => $this->ordered_on->toDateString(),
            'currency' => $this->currency,
            'exchange_rate' => $this->exchange_rate,
            'customer' => $this->customer === null ? null : [
                'id' => $this->customer->id,
                'code' => $this->customer->code,
                'name' => $this->customer->name,
            ],
            'warehouse' => ['id' => $this->warehouse->id, 'code' => $this->warehouse->code],
            'customer_reference' => $this->customer_reference,
            'note' => $this->note,
            'subtotal' => MoneyData::of($this->subtotal),
            'discount_total' => MoneyData::of($this->discount_total),
            'tax_total' => MoneyData::of($this->tax_total),
            'total' => MoneyData::of($this->total),
            'paid_total' => MoneyData::of($this->paid_total),
            'returned_total' => MoneyData::of($this->returned_total),
            'balance' => MoneyData::of($this->balance()),
            'items' => SalesOrderItemResource::collection($this->whenLoaded('items')),
            'confirmed_at' => $this->confirmed_at?->toIso8601String(),
            'fulfilled_at' => $this->fulfilled_at?->toIso8601String(),
            'cancelled_at' => $this->cancelled_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}

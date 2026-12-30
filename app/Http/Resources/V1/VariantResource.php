<?php

namespace App\Http\Resources\V1;

use App\Http\Api\AvailabilityData;
use App\Http\Api\DisplayCurrency;
use App\Http\Api\MoneyData;
use App\Models\ProductVariant;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Http\Resources\MissingValue;

/**
 * @mixin ProductVariant
 */
class VariantResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $display = DisplayCurrency::of($request);
        $availability = AvailabilityData::of($request);

        return [
            'id' => $this->id,
            'product_id' => $this->product_id,
            'sku' => $this->sku,
            'barcode' => $this->barcode,
            'options' => $this->options,
            'name' => $this->relationLoaded('product') ? $this->displayName() : new MissingValue,
            // Before tax, in ?currency= (default: the company's base currency).
            'price' => MoneyData::of($display?->convert($this->price) ?? $this->price),
            'is_active' => $this->is_active,
            // Null for items whose stock is not tracked (always available).
            'availability' => $this->when($availability !== null, fn (): ?array => $this->product->track_stock
                ? $availability?->forVariant($this->id)
                : null),
        ];
    }
}

<?php

namespace App\Http\Resources\V1;

use App\Http\Api\Includes;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/**
 * @mixin Product
 */
class ProductResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'description' => $this->description,
            'category_id' => $this->category_id,
            'brand' => $this->brand?->name,
            'unit' => $this->unit?->code,
            // Percent added on top of prices, which exclude tax.
            'tax_rate' => $this->taxRate?->rate,
            'tracking_mode' => $this->tracking_mode->value,
            'track_stock' => $this->track_stock,
            'is_active' => $this->is_active,
            'image_url' => $this->image_path === null ? null : Storage::disk(Product::IMAGE_DISK)->url($this->image_path),
            'translations' => $this->when(Includes::has($request, 'translations'), fn (): array => [
                'name' => $this->getTranslations('name'),
                'description' => $this->getTranslations('description'),
            ]),
            'variants' => VariantResource::collection($this->whenLoaded('variants')),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}

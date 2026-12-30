<?php

namespace App\Http\Resources\V1;

use App\Http\Api\Includes;
use App\Models\Category;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Category
 */
class CategoryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'parent_id' => $this->parent_id,
            'name' => $this->name,
            'slug' => $this->slug,
            'position' => $this->position,
            'is_active' => $this->is_active,
            'translations' => $this->when(Includes::has($request, 'translations'), fn (): array => [
                'name' => $this->getTranslations('name'),
            ]),
        ];
    }
}

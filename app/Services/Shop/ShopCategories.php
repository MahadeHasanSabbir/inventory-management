<?php

namespace App\Services\Shop;

use App\Enums\ShopLayout;
use App\Models\Category;

/**
 * The categories an online shop shows: active ones whose parents are all
 * active too. Read once per instance.
 */
final class ShopCategories
{
    /**
     * @var array<int, Category>|null by id, each parent followed by its children
     */
    private ?array $visible = null;

    /**
     * @return array<int, Category>
     */
    public function all(): array
    {
        if ($this->visible !== null) {
            return $this->visible;
        }

        $children = Category::query()
            ->where('is_active', true)
            ->orderBy('position')
            ->orderBy('id')
            ->get()
            ->groupBy(fn (Category $category): int => $category->parent_id ?? 0);

        $visible = [];
        $walk = function (int $parentId) use (&$walk, &$visible, $children): void {
            foreach ($children->get($parentId, []) as $category) {
                $visible[$category->id] = $category;
                $walk($category->id);
            }
        };
        $walk(0);

        return $this->visible = $visible;
    }

    public function find(string $idOrSlug): ?Category
    {
        return array_find($this->all(), fn (Category $category): bool => $category->slug === $idOrSlug)
            ?? (ctype_digit($idOrSlug) ? $this->all()[(int) $idOrSlug] ?? null : null);
    }

    /**
     * The category and those below it, by id.
     *
     * @return list<int>
     */
    public function withDescendants(Category $category): array
    {
        $ids = [$category->id];

        // Parents come first, so one pass finds every level.
        foreach ($this->all() as $candidate) {
            if (in_array($candidate->parent_id, $ids, true)) {
                $ids[] = $candidate->id;
            }
        }

        return $ids;
    }

    /**
     * From the top level down to the category; empty when the shop doesn't show it.
     *
     * @return list<Category>
     */
    public function path(?int $categoryId): array
    {
        $category = $this->all()[$categoryId ?? 0] ?? null;

        return $category === null ? [] : [...$this->path($category->parent_id), $category];
    }

    public function layout(Category $category): ShopLayout
    {
        return $category->shop_layout
            ?? ($category->parent_id === null ? ShopLayout::Standard : $this->layout($this->all()[$category->parent_id]));
    }
}

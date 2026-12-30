<?php

namespace App\Http\Api\Shop;

use App\Models\ShopPage;
use App\Support\Images\ResponsiveImages;

/**
 * Shop pages as the shop API writes them (docs/shop-api).
 */
final class PageData
{
    public function __construct(private readonly ResponsiveImages $images) {}

    /**
     * Look up the pictures of a list at once, before card() is called for each.
     *
     * @param  iterable<ShopPage>  $pages
     */
    public function load(iterable $pages): void
    {
        $this->images->load(collect($pages)->map(fn (ShopPage $page): ?string => $page->image_path));
    }

    /**
     * @return array<string, mixed>
     */
    public function card(ShopPage $page): array
    {
        return [
            'slug' => $page->slug,
            'type' => $page->type->value,
            'title' => $page->title,
            'excerpt' => $page->excerpt,
            'image' => $this->images->data($page->image_path, $page->title),
            'published_at' => $page->published_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function detail(ShopPage $page): array
    {
        return [
            ...$this->card($page),
            'html' => $page->body ?? '',
            'seo' => [
                'title' => $page->meta_title ?? $page->title,
                'description' => $page->meta_description ?? $page->excerpt,
            ],
        ];
    }
}

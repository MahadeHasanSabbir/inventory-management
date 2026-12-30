<?php

namespace App\Http\Api\Shop;

use App\Http\Api\MoneyData;
use App\Models\Company;
use App\Models\DeliveryZone;
use App\Models\ShopBanner;
use App\Models\ShopPage;
use App\Models\Storefront;
use App\Support\Images\ResponsiveImages;
use App\Support\Localization\Locales;

/**
 * The shop itself, as the shop API writes it (docs/shop-api).
 */
final class StorefrontData
{
    public function __construct(private readonly ResponsiveImages $images) {}

    /**
     * @return array<string, mixed>
     */
    public function of(Storefront $shop, Company $company): array
    {
        $banners = ShopBanner::query()->showing()->get();
        $this->images->load([$shop->logo_path, ...$banners->pluck('image_path')]);

        return [
            'name' => $shop->name,
            'tagline' => $shop->tagline,
            'logo' => $this->images->data($shop->logo_path, $shop->name),
            'colors' => ['primary' => $shop->primary_color, 'accent' => $shop->accent_color],
            'contact' => ['phone' => $shop->phone, 'email' => $shop->email, 'address' => $shop->address],
            'social' => [
                'facebook' => $shop->facebook_url,
                'instagram' => $shop->instagram_url,
                'youtube' => $shop->youtube_url,
                'whatsapp' => $shop->whatsapp === null ? null : 'https://wa.me/'.preg_replace('/\D+/', '', $shop->whatsapp),
            ],
            'currency' => $company->base_currency,
            'locales' => array_keys(Locales::options()),
            'default_locale' => Locales::resolve($company->default_locale),
            'analytics' => ['ga4_id' => $shop->ga4_id, 'meta_pixel_id' => $shop->meta_pixel_id],
            'payment_methods' => $shop->paymentMethods(),
            'banners' => $banners->map(fn (ShopBanner $banner): array => [
                'id' => $banner->id,
                'title' => $banner->title,
                'text' => $banner->text,
                'image' => $this->images->data($banner->image_path, $banner->title),
                'link' => $banner->link,
                'button' => $banner->button,
            ])->all(),
            'delivery_zones' => DeliveryZone::query()->served()->get()->map(fn (DeliveryZone $zone): array => [
                'id' => $zone->id,
                'name' => $zone->name,
                'charge' => MoneyData::of($zone->charge),
                'free_from' => MoneyData::of($zone->free_from),
            ])->all(),
            'menu_pages' => ShopPage::query()->published()->where('in_menu', true)->orderBy('position')->orderBy('id')->get(['id', 'slug', 'title'])
                ->map(fn (ShopPage $page): array => ['slug' => $page->slug, 'title' => $page->title])->all(),
            'notice' => $shop->notice,
        ];
    }
}

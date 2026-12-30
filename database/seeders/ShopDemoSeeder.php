<?php

namespace Database\Seeders;

use App\Actions\Inventory\PostStockAdjustment;
use App\Billing\Models\Subscription;
use App\Enums\AdjustmentReason;
use App\Enums\ApiAbility;
use App\Enums\BillingInterval;
use App\Enums\CompanyRole;
use App\Enums\ShopCouponType;
use App\Enums\SubscriptionStatus;
use App\Enums\WebhookEvent;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Company;
use App\Models\DeliveryZone;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ShopBanner;
use App\Models\ShopCoupon;
use App\Models\ShopPage;
use App\Models\StockAdjustment;
use App\Models\Storefront;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WebhookEndpoint;
use App\Support\Tenancy\CurrentCompany;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * A company "Demo Shop" with the catalog of the shop API's fixtures
 * (docs/shop-api/fixtures), for developing an online shop against:
 *
 *   php artisan db:seed --class=ShopDemoSeeder
 *
 * Touches no other company. Running it again adds what is missing and keeps
 * the rest, stock and the API token included.
 */
class ShopDemoSeeder extends Seeder
{
    public const string COMPANY = 'Demo Shop';

    private const string TOKEN = 'E-Shop (local)';

    private const string SHOP_URL = 'http://127.0.0.1:8100';

    private const string WEBHOOK_URL = self::SHOP_URL.'/webhooks/inventory';

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Demo data is not for production.');
        }

        $company = Company::query()->where('name', self::COMPANY)->first()
            ?? Company::factory()->bangladesh()->create(['name' => self::COMPANY]);
        $owner = User::query()->where('email', 'owner@example.com')->first()
            ?? User::factory()->create(['name' => 'Demo Owner', 'email' => 'owner@example.com']);

        if (! $company->users()->whereKey($owner->id)->exists()) {
            $company->addMember($owner, CompanyRole::Owner);
        }

        $this->subscribe($company->billing());

        app(CurrentCompany::class)->runAs($company, function () use ($company, $owner): void {
            $this->catalog($company);
            $this->storefront($company);
            $this->stock($company, $owner);
        });

        $this->token($company);
        app(CurrentCompany::class)->runAs($company, $this->webhook(...));
    }

    /**
     * A plan with the API that doesn't run out while developing.
     */
    private function subscribe(Subscription $subscription): void
    {
        $subscription->forceFill([
            'plan' => 'business',
            'interval' => BillingInterval::Year,
            'status' => SubscriptionStatus::Active,
            'trial_ends_at' => null,
            'current_period_start' => now(),
            'current_period_end' => now()->addYears(5),
        ])->save();
    }

    private function catalog(Company $company): void
    {
        $categories = [];

        foreach (self::fixture('categories') as $index => $category) {
            $categories[$category['id']] = Category::query()->firstOrCreate(['slug' => $category['slug']], [
                'name' => ['en' => $category['name'], 'bn' => self::fixture('categories', 'bn')[$index]['name']],
                'parent_id' => $category['parent_id'] === null ? null : $categories[$category['parent_id']]->id,
                'position' => $category['position'],
                'shop_layout' => $category['layout'],
                'image_path' => $this->picture($company, $category['image']),
            ]);
        }

        // Oldest first, so the newest come first in the shop, as in the fixtures.
        foreach (array_reverse(self::fixture('products')) as $card) {
            if (Product::query()->where('slug', $card['slug'])->exists()) {
                continue;
            }

            $en = self::fixture('products/'.$card['slug']);
            $bn = self::fixture('products/'.$card['slug'], 'bn');

            $product = Product::query()->create([
                'slug' => $en['slug'],
                'name' => ['en' => $en['name'], 'bn' => $bn['name']],
                'description' => ['en' => $en['description'], 'bn' => $bn['description']],
                'category_id' => $en['category_id'] === null ? null : $categories[$en['category_id']]->id,
                'brand_id' => $en['brand'] === null ? null : Brand::query()->firstOrCreate(['name' => $en['brand']['name']])->id,
                'unit_id' => $en['unit'] === null ? null : Unit::query()->firstOrCreate(['code' => $en['unit']['code']], [
                    'name' => ['en' => $en['unit']['name'], 'bn' => $bn['unit']['name']],
                    'allows_decimal' => $en['unit']['allows_decimal'],
                ])->id,
                'track_stock' => $en['variants'][0]['available'] !== null,
                'is_online' => true,
                'is_featured' => $en['is_featured'],
                'image_path' => $this->picture($company, $en['image']),
                'gallery' => array_map(fn (array $image): ?string => $this->picture($company, $image), array_slice($en['images'], 1)) ?: null,
                'specifications' => array_map(fn (array $a, array $b): array => [
                    'name' => ['en' => $a['name'], 'bn' => $b['name']],
                    'value' => ['en' => $a['value'], 'bn' => $b['value']],
                ], $en['specifications'], $bn['specifications']) ?: null,
            ]);

            foreach ($en['variants'] as $variant) {
                $product->variants()->create([
                    'sku' => $variant['sku'],
                    'barcode' => $variant['barcode'],
                    'options' => $variant['options'],
                    'price' => $variant['price']['amount'],
                    'compare_at_price' => $variant['compare_at_price']['amount'] ?? null,
                ]);
            }
        }
    }

    /**
     * The shop's settings, banners, pages, delivery areas and coupons.
     */
    private function storefront(Company $company): void
    {
        [$en, $bn] = [self::fixture('shop'), self::fixture('shop', 'bn')];
        $both = fn (string $key): array => ['en' => data_get($en, $key), 'bn' => data_get($bn, $key)];

        if (Storefront::current() === null) {
            Storefront::query()->create([
                'is_open' => true,
                'name' => $en['name'],
                'tagline' => $both('tagline'),
                'notice' => $both('notice'),
                'primary_color' => $en['colors']['primary'],
                'accent_color' => $en['colors']['accent'],
                'phone' => $en['contact']['phone'],
                'email' => $en['contact']['email'],
                'address' => $both('contact.address'),
                'facebook_url' => $en['social']['facebook'],
                'whatsapp' => '+8801711000000',
                'url' => self::SHOP_URL,
                // Made-up credentials: paying online needs those of a real sandbox store.
                'sslcommerz_enabled' => true,
                'sslcommerz_store_id' => 'demo',
                'sslcommerz_store_password' => 'demo',
            ]);
        }

        if (ShopBanner::query()->doesntExist()) {
            foreach ($en['banners'] as $index => $banner) {
                ShopBanner::query()->create([
                    'title' => $both("banners.{$index}.title"),
                    'text' => $both("banners.{$index}.text"),
                    'button' => $both("banners.{$index}.button"),
                    'image_path' => $this->picture($company, $banner['image']),
                    'link' => $banner['link'],
                    'position' => $index,
                ]);
            }
        }

        if (DeliveryZone::query()->doesntExist()) {
            foreach ($en['delivery_zones'] as $index => $zone) {
                DeliveryZone::query()->create([
                    'name' => $both("delivery_zones.{$index}.name"),
                    'charge' => $zone['charge']['amount'],
                    'free_from' => $zone['free_from']['amount'] ?? null,
                    'position' => $index,
                ]);
            }
        }

        $menu = array_column($en['menu_pages'], 'slug');

        // Oldest first, as the products.
        foreach (array_reverse(self::fixture('pages')) as $card) {
            [$page, $translated] = [self::fixture('pages/'.$card['slug']), self::fixture('pages/'.$card['slug'], 'bn')];

            ShopPage::query()->firstOrCreate(['slug' => $page['slug']], [
                'type' => $page['type'],
                'title' => ['en' => $page['title'], 'bn' => $translated['title']],
                'excerpt' => ['en' => $page['excerpt'], 'bn' => $translated['excerpt']],
                'body' => ['en' => $page['html'], 'bn' => $translated['html']],
                'image_path' => $this->picture($company, $page['image']),
                'published_at' => $page['published_at'],
                'in_menu' => in_array($page['slug'], $menu, true),
                'position' => (int) array_search($page['slug'], $menu, true),
            ]);
        }

        foreach ([
            ['code' => 'EID10', 'type' => ShopCouponType::Percent, 'percent' => '10'],
            ['code' => 'OLD5', 'type' => ShopCouponType::Percent, 'percent' => '5', 'ends_at' => now()->subDay()],
            ['code' => 'FREESHIP', 'type' => ShopCouponType::FreeDelivery, 'minimum' => '1000', 'max_uses_per_phone' => 1],
        ] as $coupon) {
            ShopCoupon::query()->firstOrCreate(['code' => $coupon['code']], $coupon);
        }
    }

    /**
     * Opening stock for items that never had any.
     */
    private function stock(Company $company, User $user): void
    {
        $main = Warehouse::ensureDefaultFor($company);

        $lines = collect(self::fixture('products'))
            ->flatMap(fn (array $card): array => self::fixture('products/'.$card['slug'])['variants'])
            ->filter(fn (array $variant): bool => (float) $variant['available'] > 0)
            ->map(fn (array $variant): array => [
                'product_variant_id' => ProductVariant::query()->where('sku', $variant['sku'])->doesntHave('stockLevels')->value('id'),
                'quantity' => $variant['available'],
                'unit_cost' => '10',
            ])
            ->whereNotNull('product_variant_id');

        if ($lines->isEmpty()) {
            return;
        }

        $opening = StockAdjustment::query()->forceCreate([
            'warehouse_id' => $main->id,
            'reason' => AdjustmentReason::Opening,
            'note' => 'Opening stock',
            'created_by' => $user->id,
        ]);
        $opening->lines()->createMany($lines);

        app(PostStockAdjustment::class)($opening, $user);
    }

    /**
     * Shown once, like in the panel: tokens are stored hashed.
     */
    private function token(Company $company): void
    {
        if ($company->tokens()->where('name', self::TOKEN)->exists()) {
            $this->command?->info('The token "'.self::TOKEN.'" exists already. Lost it? Revoke it in the panel (Demo Shop → API tokens) and run this again.');

            return;
        }

        $token = $company->createToken(self::TOKEN, [ApiAbility::ShopRead->value, ApiAbility::ShopWrite->value])->plainTextToken;
        $this->command?->info("Demo Shop API token (for the shop's .env): {$token}");
    }

    /**
     * Events for the shop on this computer. Only where the settings let
     * webhooks go there, or every delivery would fail.
     */
    private function webhook(): void
    {
        if (! config('webhooks.allow_http') || ! config('webhooks.allow_private_hosts')) {
            $this->command?->info('No webhook to '.self::WEBHOOK_URL.': WEBHOOKS_ALLOW_HTTP and WEBHOOKS_ALLOW_PRIVATE_HOSTS are off.');

            return;
        }

        $endpoint = WebhookEndpoint::query()->firstOrCreate(['url' => self::WEBHOOK_URL], [
            'description' => self::TOKEN,
            'events' => WebhookEvent::values(),
        ]);
        $this->command?->info("Webhook secret (for the shop's .env): {$endpoint->secret}");
    }

    /**
     * Copy a fixture picture to the company's folder, as an upload would.
     *
     * @param  array{url: string}|null  $image
     */
    private function picture(Company $company, ?array $image): ?string
    {
        if ($image === null) {
            return null;
        }

        $name = str_replace('-800.webp', '', basename($image['url']));
        $path = Product::imageDirectory($company->id)."/{$name}.webp";
        Storage::disk(Product::IMAGE_DISK)->put($path, (string) file_get_contents(base_path("docs/shop-api/fixtures/images/{$name}-1200.webp")));

        return $path;
    }

    /**
     * @return array<int|string, mixed>
     */
    private static function fixture(string $name, string $locale = 'en'): array
    {
        return json_decode((string) file_get_contents(base_path("docs/shop-api/fixtures/{$locale}/{$name}.json")), true, flags: JSON_THROW_ON_ERROR)['data'];
    }
}

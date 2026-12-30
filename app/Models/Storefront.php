<?php

namespace App\Models;

use App\Enums\ShopPaymentMethod;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasImages;
use App\Models\Concerns\RecordsActivity;
use App\Models\Concerns\Translatable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A company's online shop: how it looks, how to reach it and how it is paid.
 * The shop itself is another application, which reads this through the shop
 * API (docs/shop-api).
 *
 * @property int $id
 * @property int $company_id
 * @property bool $is_open
 * @property string $name
 * @property string|null $tagline
 * @property string|null $notice a line for the top of every page
 * @property string|null $logo_path
 * @property string $primary_color
 * @property string $accent_color
 * @property string|null $phone
 * @property string|null $email
 * @property string|null $address
 * @property string|null $facebook_url
 * @property string|null $instagram_url
 * @property string|null $youtube_url
 * @property string|null $whatsapp a phone number
 * @property string|null $ga4_id
 * @property string|null $meta_pixel_id
 * @property string|null $url where the shop runs
 * @property int|null $delivery_variant_id see DeliveryCharge
 * @property bool $cod_enabled
 * @property int|null $cod_cancel_days after how many days an unpacked cash order is cancelled; null: never
 * @property bool $sslcommerz_enabled
 * @property bool $sslcommerz_sandbox
 * @property string|null $sslcommerz_store_id
 * @property string|null $sslcommerz_store_password
 * @property Carbon|null $sslcommerz_password_changed_at for the activity log, which leaves the password out
 */
#[Fillable([
    'is_open', 'name', 'tagline', 'notice', 'logo_path', 'primary_color', 'accent_color',
    'phone', 'email', 'address', 'facebook_url', 'instagram_url', 'youtube_url', 'whatsapp',
    'ga4_id', 'meta_pixel_id', 'url', 'cod_enabled', 'cod_cancel_days',
    'sslcommerz_enabled', 'sslcommerz_sandbox', 'sslcommerz_store_id', 'sslcommerz_store_password',
])]
#[Hidden(['sslcommerz_store_password'])]
class Storefront extends Model
{
    use BelongsToCompany, HasImages, RecordsActivity, Translatable;

    /**
     * @var list<string>
     */
    public array $translatable = ['tagline', 'notice', 'address'];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'is_open' => false,
        'tagline' => null,
        'notice' => null,
        'logo_path' => null,
        'primary_color' => '#0f766e',
        'accent_color' => '#f59e0b',
        'phone' => null,
        'email' => null,
        'address' => null,
        'facebook_url' => null,
        'instagram_url' => null,
        'youtube_url' => null,
        'whatsapp' => null,
        'ga4_id' => null,
        'meta_pixel_id' => null,
        'url' => null,
        'delivery_variant_id' => null,
        'cod_enabled' => true,
        'cod_cancel_days' => 3,
        'sslcommerz_enabled' => false,
        'sslcommerz_sandbox' => true,
        'sslcommerz_store_id' => null,
        'sslcommerz_store_password' => null,
        'sslcommerz_password_changed_at' => null,
    ];

    protected function casts(): array
    {
        return [
            'is_open' => 'boolean',
            'cod_enabled' => 'boolean',
            'cod_cancel_days' => 'integer',
            'sslcommerz_enabled' => 'boolean',
            'sslcommerz_sandbox' => 'boolean',
            'sslcommerz_store_password' => 'encrypted',
            'sslcommerz_password_changed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Storefront $shop): void {
            if ($shop->isDirty('sslcommerz_store_password')) {
                $shop->sslcommerz_password_changed_at = now();
            }
        });
    }

    /**
     * @return list<string>
     */
    protected static function imageColumns(): array
    {
        return ['logo_path'];
    }

    /**
     * The current company's shop, if it was set up.
     */
    public static function current(): ?self
    {
        return static::query()->first();
    }

    /**
     * The current company's shop, or a new one with what the company already told us.
     */
    public static function currentOrNew(Company $company): self
    {
        return static::current() ?? new self([
            'name' => $company->name,
            'phone' => $company->phone,
            'email' => $company->email,
            'address' => array_filter([config('app.fallback_locale') => $company->address]),
        ]);
    }

    /**
     * How customers can pay now.
     *
     * @return list<string>
     */
    public function paymentMethods(): array
    {
        return array_column(array_filter(ShopPaymentMethod::cases(), $this->takes(...)), 'value');
    }

    public function takes(ShopPaymentMethod $method): bool
    {
        return match ($method) {
            ShopPaymentMethod::CashOnDelivery => $this->cod_enabled,
            ShopPaymentMethod::SslCommerz => $this->sslcommerz_enabled && filled($this->sslcommerz_store_id) && filled($this->sslcommerz_store_password),
        };
    }
}

<?php

namespace App\Models;

use App\Billing\Models\Subscription;
use App\Enums\CompanyRole;
use App\Models\Concerns\RecordsActivity;
use Database\Factories\CompanyFactory;
use Filament\Models\Contracts\HasCurrentTenantLabel;
use Filament\Models\Contracts\HasName;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\HasApiTokens;

/**
 * The tenant. Not itself tenant-scoped: access is checked through membership.
 * It also owns the API tokens: an API request acts as the company, not as a user.
 *
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property string $country
 * @property string $base_currency
 * @property string $timezone
 * @property string $default_locale
 * @property string $billing_gateway
 * @property array<string, mixed>|null $settings
 * @property Carbon|null $suspended_at
 * @property-read Subscription|null $subscription
 */
#[Fillable([
    'name', 'slug', 'country', 'base_currency', 'timezone', 'default_locale',
    'logo_path', 'email', 'phone', 'address', 'tax_number', 'settings', 'billing_gateway',
])]
class Company extends Model implements HasCurrentTenantLabel, HasName
{
    /** @use HasFactory<CompanyFactory> */
    use HasApiTokens, HasFactory, RecordsActivity, SoftDeletes;

    public const string GATEWAY_STRIPE = 'stripe';

    public const string GATEWAY_SSLCOMMERZ = 'sslcommerz';

    /**
     * Defaults matching the table, so freshly created models have every column.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'timezone' => 'UTC',
        'default_locale' => 'en',
        'logo_path' => null,
        'email' => null,
        'phone' => null,
        'address' => null,
        'tax_number' => null,
        'settings' => null,
        'suspended_at' => null,
    ];

    protected function casts(): array
    {
        return [
            'settings' => 'array',
            'suspended_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Company $company): void {
            $company->slug = filled($company->slug) ? $company->slug : static::uniqueSlug($company->name);
            $company->billing_gateway ??= static::gatewayFor($company->country, $company->base_currency);
        });

        // Every company starts on a free trial.
        static::created(function (Company $company): void {
            $company->setRelation('subscription', Subscription::startTrial($company));
        });
    }

    /**
     * SSLCommerz for Bangladeshi companies billed in BDT, Stripe for everyone else.
     */
    /**
     * The billing gateways, by key, with their names.
     *
     * @return array<string, string>
     */
    public static function gatewayOptions(): array
    {
        return [self::GATEWAY_STRIPE => 'Stripe', self::GATEWAY_SSLCOMMERZ => 'SSLCommerz'];
    }

    public static function gatewayFor(?string $country, ?string $currency): string
    {
        return $country === 'BD' && $currency === 'BDT' ? self::GATEWAY_SSLCOMMERZ : self::GATEWAY_STRIPE;
    }

    /**
     * Slugs that would collide with panel routes under /app.
     */
    public const array RESERVED_SLUGS = [
        'new', 'login', 'logout', 'register', 'profile', 'invitations',
        'password-reset', 'email-verification', 'multi-factor-authentication', 'admin', 'api',
    ];

    public static function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'company';
        $slug = $base;

        while (in_array($slug, self::RESERVED_SLUGS, true) || static::withTrashed()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.Str::lower(Str::random(4));
        }

        return $slug;
    }

    /**
     * @return HasOne<Subscription, $this>
     */
    public function subscription(): HasOne
    {
        return $this->hasOne(Subscription::class);
    }

    /**
     * The subscription, starting a trial for a company that has none (made before billing existed).
     */
    public function billing(): Subscription
    {
        return $this->subscription ?? tap(Subscription::startTrial($this), fn (Subscription $subscription) => $this->setRelation('subscription', $subscription));
    }

    /**
     * @return BelongsToMany<User, $this>
     */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withTimestamps();
    }

    /**
     * @return HasMany<CompanyInvitation, $this>
     */
    public function invitations(): HasMany
    {
        return $this->hasMany(CompanyInvitation::class);
    }

    /**
     * @return HasMany<ExchangeRate, $this>
     */
    public function exchangeRates(): HasMany
    {
        return $this->hasMany(ExchangeRate::class);
    }

    /**
     * @return HasMany<Category, $this>
     */
    public function categories(): HasMany
    {
        return $this->hasMany(Category::class);
    }

    /**
     * @return HasMany<Brand, $this>
     */
    public function brands(): HasMany
    {
        return $this->hasMany(Brand::class);
    }

    /**
     * @return HasMany<Unit, $this>
     */
    public function units(): HasMany
    {
        return $this->hasMany(Unit::class);
    }

    /**
     * @return HasMany<TaxRate, $this>
     */
    public function taxRates(): HasMany
    {
        return $this->hasMany(TaxRate::class);
    }

    /**
     * @return HasMany<Product, $this>
     */
    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    /**
     * @return HasMany<ProductVariant, $this>
     */
    public function productVariants(): HasMany
    {
        return $this->hasMany(ProductVariant::class);
    }

    /**
     * @return HasMany<Warehouse, $this>
     */
    public function warehouses(): HasMany
    {
        return $this->hasMany(Warehouse::class);
    }

    /**
     * @return HasMany<Supplier, $this>
     */
    public function suppliers(): HasMany
    {
        return $this->hasMany(Supplier::class);
    }

    /**
     * The start of today where the company is.
     */
    public function today(): Carbon
    {
        return Carbon::now($this->timezone)->startOfDay();
    }

    /**
     * The logo as a local file (for PDFs), if one was uploaded and is still there.
     */
    public function logoFile(): ?string
    {
        $path = $this->getAttribute('logo_path');

        if (! is_string($path) || $path === '' || ! Storage::disk('public')->exists($path)) {
            return null;
        }

        return Storage::disk('public')->path($path);
    }

    /**
     * Inventory settings (settings.inventory.*) a company has not changed.
     */
    public const array INVENTORY_DEFAULTS = [
        'expiry_alert_days' => 30,
        'review_period_days' => 7,
        'default_lead_time_days' => 7,
    ];

    /**
     * Days ahead that batches count as "expiring soon" in alerts and reports.
     */
    public function expiryAlertDays(): int
    {
        return max(0, (int) $this->setting('inventory.expiry_alert_days', self::INVENTORY_DEFAULTS['expiry_alert_days']));
    }

    /**
     * Days between purchasing rounds: reorder suggestions cover demand until the next one.
     */
    public function reorderReviewDays(): int
    {
        return max(0, (int) $this->setting('inventory.review_period_days', self::INVENTORY_DEFAULTS['review_period_days']));
    }

    /**
     * Supplier lead time to assume for items with none set on the item or its preferred supplier.
     */
    public function defaultLeadTimeDays(): int
    {
        return max(0, (int) $this->setting('inventory.default_lead_time_days', self::INVENTORY_DEFAULTS['default_lead_time_days']));
    }

    public function isSuspended(): bool
    {
        return $this->suspended_at !== null;
    }

    public function setting(string $key, mixed $default = null): mixed
    {
        return data_get($this->settings ?? [], $key, $default);
    }

    public function requiresMfaFor(User $user): bool
    {
        if (! $this->setting('security.require_mfa_for_admins', false)) {
            return false;
        }

        return $user->roleIn($this)?->isPrivileged() ?? false;
    }

    /**
     * Add a user to this company with a role. Replaces any role they had here.
     */
    public function addMember(User $user, CompanyRole $role): void
    {
        $this->users()->syncWithoutDetaching([$user->getKey()]);
        $user->assignRoleIn($this, $role);
    }

    public function removeMember(User $user): void
    {
        $user->assignRoleIn($this, null);
        $this->users()->detach($user->getKey());

        if ($user->last_company_id === $this->getKey()) {
            $user->forceFill(['last_company_id' => null])->save();
        }
    }

    public function getFilamentName(): string
    {
        return $this->name;
    }

    public function getCurrentTenantLabel(): string
    {
        return __('tenancy.current_company');
    }

    /**
     * A company's own changes go into its own audit trail.
     */
    protected function activityCompanyId(): ?int
    {
        return $this->getKey();
    }
}

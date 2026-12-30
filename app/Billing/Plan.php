<?php

namespace App\Billing;

use App\Enums\BillingInterval;
use Brick\Money\Money;
use InvalidArgumentException;

/**
 * One plan of config/plans.php: its prices, limits and features.
 */
final readonly class Plan
{
    public const array LIMITS = ['users', 'products', 'warehouses', 'pos_registers', 'monthly_orders'];

    /**
     * @param  array<string, array<string, string>>  $prices  currency => interval => amount
     * @param  array<string, int|null>  $limits  null: unlimited
     * @param  list<string>  $features
     */
    public function __construct(
        public string $key,
        private array $prices,
        private array $limits,
        private array $features,
        private ?int $apiRequestsPerMinute = null,
    ) {}

    /**
     * @param  array{prices?: array<string, array<string, string>>, limits?: array<string, int|null>, features?: list<string>, api_requests_per_minute?: int}  $config
     */
    public static function fromConfig(string $key, array $config): self
    {
        return new self($key, $config['prices'] ?? [], $config['limits'] ?? [], $config['features'] ?? [], $config['api_requests_per_minute'] ?? null);
    }

    public static function find(string $key): ?self
    {
        $config = config('plans.plans.'.$key);

        return is_array($config) ? self::fromConfig($key, $config) : null;
    }

    public static function get(string $key): self
    {
        return self::find($key) ?? throw new InvalidArgumentException("Unknown plan [{$key}].");
    }

    /**
     * Every plan, cheapest first (as configured).
     *
     * @return list<self>
     */
    public static function all(): array
    {
        $plans = [];

        foreach ((array) config('plans.plans') as $key => $config) {
            $plans[] = self::fromConfig((string) $key, $config);
        }

        return $plans;
    }

    public function label(): string
    {
        return __('billing.plans.'.$this->key);
    }

    public function price(string $currency, BillingInterval $interval): ?Money
    {
        $amount = $this->prices[$currency][$interval->value] ?? null;

        return $amount === null ? null : Money::of($amount, $currency);
    }

    /**
     * Currencies the plan has prices in.
     *
     * @return list<string>
     */
    public function currencies(): array
    {
        return array_keys($this->prices);
    }

    /**
     * The most allowed, or null for no limit.
     */
    public function limit(string $limit): ?int
    {
        return $this->limits[$limit] ?? null;
    }

    public function hasFeature(string $feature): bool
    {
        return in_array($feature, $this->features, true);
    }

    /**
     * How many API requests one token may make per minute.
     */
    public function apiRequestsPerMinute(): int
    {
        return $this->apiRequestsPerMinute ?? (int) config('plans.api_requests_per_minute', 60);
    }

    /**
     * @return list<string>
     */
    public function features(): array
    {
        return $this->features;
    }
}

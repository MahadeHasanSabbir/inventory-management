<?php

namespace App\Support\Payments;

use App\Models\Storefront;
use Brick\Math\BigDecimal;
use Brick\Money\Money;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * SSLCommerz's hosted payment page (API v4) for one store: the platform's own
 * (subscriptions) or a company's (its online shop).
 *
 * What a browser or an IPN says about a payment is only a hint. It counts once
 * validate() returns it and pays() finds it is the right one.
 */
final readonly class SslCommerz
{
    /** What one payment can be, in BDT. */
    private const int MIN_BDT = 10;

    private const int MAX_BDT = 500_000;

    public function __construct(
        private string $storeId,
        private string $storePassword,
        private bool $sandbox,
        private int $timeout = 30,
    ) {}

    public static function forPlatform(): self
    {
        return new self(
            (string) config('services.sslcommerz.store_id'),
            (string) config('services.sslcommerz.store_password'),
            (bool) config('services.sslcommerz.sandbox'),
        );
    }

    public static function forShop(Storefront $shop): self
    {
        // Someone is waiting for the page.
        return new self((string) $shop->sslcommerz_store_id, (string) $shop->sslcommerz_store_password, $shop->sslcommerz_sandbox, timeout: 10);
    }

    public static function accepts(Money $amount): bool
    {
        return $amount->getCurrency()->getCurrencyCode() === 'BDT'
            ? $amount->isGreaterThanOrEqualTo(self::MIN_BDT) && $amount->isLessThanOrEqualTo(self::MAX_BDT)
            : $amount->isPositive();
    }

    /**
     * Open a payment session: the page to send the customer to, or null when
     * SSLCommerz refuses or can't be reached.
     *
     * @param  array<string, string>  $fields
     */
    public function openSession(array $fields): ?string
    {
        $response = $this->send(fn (PendingRequest $http): Response => $http->asForm()->post($this->url('/gwprocess/v4/api.php'), [...$this->credentials(), ...$fields]));
        $url = $response?->json('GatewayPageURL');

        return $response?->json('status') === 'SUCCESS' && is_string($url) && $url !== '' ? $url : null;
    }

    /**
     * What SSLCommerz knows about a payment; null when it can't be reached.
     *
     * @return array<string, mixed>|null
     */
    public function validate(string $validationId): ?array
    {
        $answer = $this->get('/validator/api/validationserverAPI.php', ['val_id' => $validationId]);

        return is_array($answer) ? $answer : null;
    }

    /**
     * Validation ids of the payments made for a transaction id, for when no
     * notice arrived. Null when SSLCommerz can't tell.
     *
     * @return list<string>|null
     */
    public function validationIds(string $transactionId): ?array
    {
        $answer = $this->get('/validator/api/merchantTransIDvalidationAPI.php', ['tran_id' => $transactionId]);

        if (! is_array($answer) || ($answer['APIConnect'] ?? null) !== 'DONE') {
            return null;
        }

        $ids = array_column(array_filter((array) ($answer['element'] ?? []), is_array(...)), 'val_id');

        return array_values(array_unique(array_filter($ids, fn (mixed $id): bool => is_string($id) && $id !== '')));
    }

    /**
     * Whether a validation is a completed payment of this transaction, for
     * this amount in this currency.
     *
     * @param  array<string, mixed>  $validation
     */
    public static function pays(array $validation, string $transactionId, Money $amount): bool
    {
        $paid = $validation['currency_amount'] ?? $validation['amount'] ?? null;
        $currency = $validation['currency_type'] ?? $validation['currency'] ?? null;

        return in_array($validation['status'] ?? null, ['VALID', 'VALIDATED'], true)
            && ($validation['tran_id'] ?? null) === $transactionId
            && $currency === $amount->getCurrency()->getCurrencyCode()
            && is_numeric($paid)
            && BigDecimal::of((string) $paid)->isEqualTo($amount->getAmount());
    }

    /**
     * @param  array<string, string>  $query
     */
    private function get(string $path, array $query): mixed
    {
        return $this->send(fn (PendingRequest $http): Response => $http->get($this->url($path), [...$query, ...$this->credentials(), 'format' => 'json', 'v' => 1]))?->json();
    }

    /**
     * @param  callable(PendingRequest): Response  $request
     */
    private function send(callable $request): ?Response
    {
        try {
            $response = $request(Http::timeout($this->timeout));
        } catch (ConnectionException) {
            return null;
        }

        return $response->successful() ? $response : null;
    }

    /**
     * @return array{store_id: string, store_passwd: string}
     */
    private function credentials(): array
    {
        return ['store_id' => $this->storeId, 'store_passwd' => $this->storePassword];
    }

    private function url(string $path): string
    {
        return ($this->sandbox ? 'https://sandbox.sslcommerz.com' : 'https://securepay.sslcommerz.com').$path;
    }
}

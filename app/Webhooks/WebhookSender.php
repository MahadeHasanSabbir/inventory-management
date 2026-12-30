<?php

namespace App\Webhooks;

use App\Enums\WebhookDeliveryStatus;
use App\Models\WebhookDelivery;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Makes one attempt at a delivery and records the outcome on it.
 */
final class WebhookSender
{
    /**
     * Problems no retry fixes (a disabled endpoint, a refused URL) fail the
     * delivery at once; other failures leave it pending for the caller to retry.
     *
     * @return WebhookDeliveryStatus succeeded (any 2xx), pending (worth retrying) or failed
     */
    public function attempt(WebhookDelivery $delivery): WebhookDeliveryStatus
    {
        $endpoint = $delivery->endpoint;
        $delivery->attempts++;

        if ($endpoint === null || ! $endpoint->is_active) {
            return $this->record($delivery, false, error: __('api.delivery_errors.endpoint_disabled'), final: true);
        }

        try {
            $address = WebhookUrlGuard::check($endpoint->url);
        } catch (UnsafeWebhookUrl $e) {
            return $this->record($delivery, false, error: $e->getMessage(), final: true);
        }

        $body = (string) json_encode($delivery->payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $timestamp = now()->getTimestamp();

        try {
            $response = Http::timeout((int) config('webhooks.timeout', 10))
                ->connectTimeout(5)
                ->withoutRedirecting()
                ->withOptions(['curl' => [CURLOPT_RESOLVE => [self::pin($endpoint->url, $address)]]])
                ->withHeaders([
                    'User-Agent' => config('app.name').' Webhooks',
                    'X-Webhook-Id' => $delivery->uuid,
                    'X-Webhook-Event' => $delivery->event,
                    WebhookSignature::HEADER => WebhookSignature::header($endpoint->secret, $timestamp, $body),
                ])
                ->withBody($body, 'application/json')
                ->post($endpoint->url);
        } catch (ConnectionException $e) {
            return $this->record($delivery, false, error: Str::limit($e->getMessage(), 490));
        }

        return $this->record($delivery, $response->successful(), $response);
    }

    /**
     * No attempts left: give up on the delivery.
     */
    public function giveUp(WebhookDelivery $delivery): void
    {
        $delivery->status = WebhookDeliveryStatus::Failed;
        $delivery->save();
    }

    private function record(WebhookDelivery $delivery, bool $succeeded, ?Response $response = null, ?string $error = null, bool $final = false): WebhookDeliveryStatus
    {
        $delivery->forceFill([
            'response_status' => $response?->status(),
            'response_body' => $response === null ? null : Str::limit($response->body(), WebhookDelivery::BODY_LIMIT),
            'error' => $error ?? ($succeeded ? null : __('api.delivery_errors.http_status', ['status' => $response?->status()])),
        ]);

        if ($succeeded) {
            $delivery->status = WebhookDeliveryStatus::Succeeded;
            $delivery->delivered_at = now();
        } elseif ($final) {
            $delivery->status = WebhookDeliveryStatus::Failed;
        }

        $delivery->save();
        $delivery->endpoint?->forceFill([$succeeded ? 'last_succeeded_at' : 'last_failed_at' => now()])->save();

        return $delivery->status;
    }

    /**
     * "host:port:address" for curl, so it connects to the address the guard checked.
     */
    private static function pin(string $url, string $address): string
    {
        $parts = parse_url($url);
        $port = $parts['port'] ?? (strtolower($parts['scheme'] ?? '') === 'http' ? 80 : 443);
        $address = str_contains($address, ':') ? '['.$address.']' : $address;

        return trim((string) ($parts['host'] ?? ''), '[]').':'.$port.':'.$address;
    }
}

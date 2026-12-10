<?php

namespace App\Jobs;

use App\Enums\WebhookDeliveryStatus;
use App\Jobs\Middleware\WithCompanyContext;
use App\Models\WebhookDelivery;
use App\Webhooks\WebhookSender;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Sends a webhook delivery, retrying with growing waits (config webhooks.backoff)
 * until it is accepted or out of attempts. Failures are recorded on the
 * delivery rather than thrown, so the queue's failed-jobs log stays for real bugs.
 */
class DeliverWebhook implements ShouldQueue
{
    use Queueable;

    /**
     * Retries are releases, counted by the queue too; one spare for safety.
     */
    public int $tries;

    public function __construct(public readonly int $companyId, public readonly int $deliveryId)
    {
        $this->tries = self::maxAttempts() + 1;
    }

    /**
     * @return list<object>
     */
    public function middleware(): array
    {
        return [new WithCompanyContext($this->companyId)];
    }

    public function handle(WebhookSender $sender): void
    {
        $delivery = WebhookDelivery::query()->with('endpoint')->find($this->deliveryId);

        if ($delivery === null || $delivery->status !== WebhookDeliveryStatus::Pending) {
            return;
        }

        if ($sender->attempt($delivery) !== WebhookDeliveryStatus::Pending) {
            return;
        }

        if ($delivery->attempts >= self::maxAttempts()) {
            $sender->giveUp($delivery);

            return;
        }

        /** @var list<int> $backoff */
        $backoff = config('webhooks.backoff', [60]);
        $this->release($backoff[min($delivery->attempts - 1, count($backoff) - 1)]);
    }

    private static function maxAttempts(): int
    {
        return (int) config('webhooks.max_attempts', 8);
    }
}

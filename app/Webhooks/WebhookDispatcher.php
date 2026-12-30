<?php

namespace App\Webhooks;

use App\Billing\PlanLimits;
use App\Enums\WebhookEvent;
use App\Jobs\DeliverWebhook;
use App\Models\Company;
use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use App\Support\Tenancy\CurrentCompany;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Queues an event for every active endpoint of the company subscribed to it.
 *
 * Events wait for the database transaction to commit (nothing is sent for
 * work that rolled back), and one subject is sent once per transaction: ten
 * stock moves of one item in one sale send one stock.changed, built from the
 * state after the commit. Companies whose plan lacks webhooks send nothing.
 */
final class WebhookDispatcher
{
    /**
     * Subjects already waiting for the commit, by "company:event:subject".
     *
     * @var array<string, true>
     */
    private array $pending = [];

    /**
     * Whether any active endpoint receives the event, by "company:event".
     *
     * @var array<string, bool>
     */
    private array $listening = [];

    public function __construct(private readonly CurrentCompany $current) {}

    /**
     * @param  string  $subject  what the event is about, e.g. "variant:12" (for sending it once)
     * @param  Closure(): (array<string, mixed>|null)  $data  the event's data, built after the commit (null: send nothing)
     */
    public function dispatch(WebhookEvent $event, string $subject, Closure $data, ?Company $company = null): void
    {
        $company ??= $this->current->get();

        if ($company === null || ! $this->wanted($event, $company)) {
            return;
        }

        $key = $company->id.':'.$event->value.':'.$subject;

        if (isset($this->pending[$key])) {
            return;
        }

        $this->pending[$key] = true;

        DB::afterCommit(function () use ($key, $event, $data, $company): void {
            unset($this->pending[$key]);

            $this->current->runAs($company, fn () => $this->send($event, $data));
        });
    }

    /**
     * Whether the company sends the event to anyone.
     */
    public function wanted(WebhookEvent $event, Company $company): bool
    {
        return PlanLimits::hasFeature($company, 'webhooks') && $this->listening($company, $event);
    }

    /**
     * Forget which events have endpoints (an endpoint was added, changed or removed).
     */
    public function forgetEndpoints(): void
    {
        $this->listening = [];
    }

    private function listening(Company $company, WebhookEvent $event): bool
    {
        return $this->listening[$company->id.':'.$event->value] ??= WebhookEndpoint::withoutCompanyScope()
            ->where('company_id', $company->id)
            ->receiving($event)
            ->exists();
    }

    /**
     * @param  Closure(): (array<string, mixed>|null)  $data
     */
    private function send(WebhookEvent $event, Closure $data): void
    {
        $endpoints = WebhookEndpoint::query()->receiving($event)->get();

        if ($endpoints->isEmpty() || ($payload = $data()) === null) {
            return;
        }

        foreach ($endpoints as $endpoint) {
            $uuid = (string) Str::uuid();

            $delivery = WebhookDelivery::query()->create([
                'webhook_endpoint_id' => $endpoint->id,
                'uuid' => $uuid,
                'event' => $event->value,
                'payload' => [
                    'id' => $uuid,
                    'event' => $event->value,
                    'created_at' => now()->toIso8601String(),
                    'data' => $payload,
                ],
            ]);

            DeliverWebhook::dispatch($delivery->company_id, $delivery->id);
        }
    }
}

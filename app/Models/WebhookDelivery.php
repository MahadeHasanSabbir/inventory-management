<?php

namespace App\Models;

use App\Enums\WebhookDeliveryStatus;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One event sent (or being sent) to one endpoint, with what happened on the last attempt.
 *
 * @property int $id
 * @property int $company_id
 * @property int $webhook_endpoint_id
 * @property string $uuid
 * @property string $event
 * @property array<string, mixed> $payload
 * @property WebhookDeliveryStatus $status
 * @property int $attempts
 * @property int|null $response_status
 * @property string|null $response_body
 * @property string|null $error
 * @property Carbon|null $delivered_at
 * @property-read WebhookEndpoint|null $endpoint
 */
#[Fillable(['webhook_endpoint_id', 'uuid', 'event', 'payload'])]
class WebhookDelivery extends Model
{
    use BelongsToCompany, MassPrunable;

    /**
     * Response bodies are kept up to this many characters.
     */
    public const int BODY_LIMIT = 2000;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'pending',
        'attempts' => 0,
        'response_status' => null,
        'response_body' => null,
        'error' => null,
        'delivered_at' => null,
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'status' => WebhookDeliveryStatus::class,
            'attempts' => 'integer',
            'response_status' => 'integer',
            'delivered_at' => 'datetime',
        ];
    }

    /**
     * Old delivery logs, across all companies (run by model:prune, without a company).
     *
     * @return Builder<static>
     */
    public function prunable(): Builder
    {
        return static::withoutCompanyScope()
            ->where('created_at', '<', now()->subDays((int) config('webhooks.retention_days', 30)));
    }

    /**
     * @return BelongsTo<WebhookEndpoint, $this>
     */
    public function endpoint(): BelongsTo
    {
        return $this->belongsTo(WebhookEndpoint::class, 'webhook_endpoint_id');
    }
}

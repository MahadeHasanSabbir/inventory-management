<?php

namespace App\Models;

use App\Enums\WebhookEvent;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\RecordsActivity;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * A URL in the company's shop (or elsewhere) that receives events it subscribed to.
 * Each delivery is signed with the endpoint's secret.
 *
 * @property int $id
 * @property int $company_id
 * @property string $url
 * @property string|null $description
 * @property string $secret
 * @property list<string|WebhookEvent> $events saved as event names
 * @property bool $is_active
 * @property Carbon|null $last_succeeded_at
 * @property Carbon|null $last_failed_at
 */
#[Fillable(['url', 'description', 'events', 'is_active'])]
#[Hidden(['secret'])]
class WebhookEndpoint extends Model
{
    use BelongsToCompany, RecordsActivity;

    public const string SECRET_PREFIX = 'whsec_';

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'description' => null,
        'is_active' => true,
        'last_succeeded_at' => null,
        'last_failed_at' => null,
    ];

    /**
     * Updated on every delivery; the deliveries log has them.
     *
     * @return list<string>
     */
    protected function activityIgnoredChanges(): array
    {
        return ['last_succeeded_at', 'last_failed_at'];
    }

    protected function casts(): array
    {
        return [
            'secret' => 'encrypted',
            'events' => 'array',
            'is_active' => 'boolean',
            'last_succeeded_at' => 'datetime',
            'last_failed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (WebhookEndpoint $endpoint): void {
            if (blank($endpoint->getAttribute('secret'))) {
                $endpoint->secret = self::newSecret();
            }
        });

        static::saving(function (WebhookEndpoint $endpoint): void {
            $endpoint->url = trim($endpoint->url);
            $endpoint->events = WebhookEvent::only($endpoint->events);
        });
    }

    public static function newSecret(): string
    {
        return self::SECRET_PREFIX.Str::random(40);
    }

    public function rotateSecret(): void
    {
        $this->secret = self::newSecret();
        $this->save();
    }

    /**
     * Active endpoints subscribed to an event.
     *
     * @param  Builder<WebhookEndpoint>  $query
     */
    public function scopeReceiving(Builder $query, WebhookEvent $event): void
    {
        $query->where('is_active', true)->whereJsonContains('events', $event->value);
    }

    /**
     * @return HasMany<WebhookDelivery, $this>
     */
    public function deliveries(): HasMany
    {
        return $this->hasMany(WebhookDelivery::class);
    }
}

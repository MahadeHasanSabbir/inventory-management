<?php

namespace App\Models;

use App\Enums\LoginEventType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A sign-in, failed attempt, sign-out or lockout, on either panel. Platform
 * data (a user can belong to many companies), shown in the admin panel.
 *
 * @property int $id
 * @property int|null $user_id
 * @property string|null $email
 * @property LoginEventType $event
 * @property string|null $ip_address
 * @property string|null $user_agent
 * @property Carbon $created_at
 */
class LoginEvent extends Model
{
    use MassPrunable;

    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'event' => LoginEventType::class,
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return Builder<static>
     */
    public function prunable(): Builder
    {
        return static::query()->where('created_at', '<', now()->subDays(config('security.login_events_retention_days')));
    }
}

<?php

namespace App\Models;

use App\Enums\IpBlockReason;
use App\Support\Security\IpBlocklist;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An address or range refused by the site. Platform data. Written through
 * IpBlocklist, which also decides who a block applies to.
 *
 * @property int $id
 * @property string $address
 * @property IpBlockReason $reason
 * @property string|null $note
 * @property Carbon|null $blocked_until null: until lifted
 * @property int|null $blocked_by
 * @property Carbon $created_at
 */
class BlockedIp extends Model
{
    use MassPrunable;

    /** Expired blocks stay this long, so repeat offenders can be recognised. */
    private const int KEEP_EXPIRED_DAYS = 30;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'reason' => IpBlockReason::class,
            'blocked_until' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saved(fn () => IpBlocklist::forget());
        static::deleted(fn () => IpBlocklist::forget());
    }

    public function isActive(): bool
    {
        return $this->blocked_until === null || $this->blocked_until->isFuture();
    }

    /**
     * Blocks in force right now.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public static function whereActive(Builder $query): Builder
    {
        return $query->where(fn (Builder $query) => $query->whereNull('blocked_until')->orWhere('blocked_until', '>', now()));
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function blocker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'blocked_by');
    }

    /**
     * @return Builder<static>
     */
    public function prunable(): Builder
    {
        return static::query()->where('blocked_until', '<', now()->subDays(self::KEEP_EXPIRED_DAYS));
    }
}

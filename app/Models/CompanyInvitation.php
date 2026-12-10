<?php

namespace App\Models;

use App\Enums\CompanyRole;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\RecordsActivity;
use Database\Factories\CompanyInvitationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property int $company_id
 * @property string $email
 * @property CompanyRole $role
 * @property string $token_hash
 * @property Carbon $expires_at
 * @property Carbon|null $accepted_at
 */
#[Fillable(['email', 'role', 'invited_by', 'expires_at'])]
#[Hidden(['token_hash'])]
class CompanyInvitation extends Model
{
    use BelongsToCompany, RecordsActivity;

    /** @use HasFactory<CompanyInvitationFactory> */
    use HasFactory;

    public const int VALID_DAYS = 7;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'invited_by' => null,
        'accepted_at' => null,
    ];

    protected function casts(): array
    {
        return [
            'role' => CompanyRole::class,
            'expires_at' => 'datetime',
            'accepted_at' => 'datetime',
        ];
    }

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    /**
     * Issue a fresh token for this invitation (new or resent) and return the plain value.
     */
    public function refreshToken(): string
    {
        $token = Str::random(48);

        $this->forceFill([
            'token_hash' => static::hashToken($token),
            'expires_at' => now()->addDays(self::VALID_DAYS),
        ]);

        return $token;
    }

    /**
     * Look an invitation up by its plain token, across companies (the token is the credential).
     */
    public static function findByToken(string $token): ?self
    {
        return static::withoutCompanyScope()
            ->where('token_hash', static::hashToken($token))
            ->first();
    }

    public function isPending(): bool
    {
        return $this->accepted_at === null && $this->expires_at->isFuture();
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopePending(Builder $query): void
    {
        $query->whereNull('accepted_at')->where('expires_at', '>', now());
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function inviter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by');
    }
}

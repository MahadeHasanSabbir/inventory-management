<?php

namespace App\Models;

use App\Enums\PaymentKind;
use App\Enums\PaymentMethod;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasDocumentNumber;
use App\Models\Concerns\RecordsActivity;
use App\Support\Money\MoneyCast;
use Brick\Money\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A cashier's shift on a register, from opening the drawer to counting it
 * at closing. Sales rung up in it are sales orders with channel = pos, in
 * the session's currency (the company's base currency when it opened).
 *
 * @property int $id
 * @property int $company_id
 * @property string $number
 * @property int $pos_register_id
 * @property string $currency
 * @property int $opened_by
 * @property Carbon $opened_at
 * @property Money $opening_cash
 * @property Money|null $expected_cash
 * @property Money|null $counted_cash
 * @property Carbon|null $closed_at
 * @property int|null $closed_by
 * @property string|null $closing_note
 * @property int|null $created_by
 * @property-read PosRegister $register
 * @property-read User $cashier
 * @property-read User|null $closer
 */
class PosSession extends Model
{
    use BelongsToCompany, HasDocumentNumber, RecordsActivity;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'opening_cash' => 0,
        'expected_cash' => null,
        'counted_cash' => null,
        'closed_at' => null,
        'closed_by' => null,
        'closing_note' => null,
    ];

    /**
     * @var array<string, Money>|null takingsByMethod(), worked out once per instance
     */
    private ?array $takings = null;

    public static function numberPrefix(): string
    {
        return 'POS-';
    }

    protected function casts(): array
    {
        return [
            'opened_at' => 'datetime',
            'closed_at' => 'datetime',
            'opening_cash' => MoneyCast::class.':currency',
            'expected_cash' => MoneyCast::class.':currency',
            'counted_cash' => MoneyCast::class.':currency',
        ];
    }

    /**
     * @return BelongsTo<PosRegister, $this>
     */
    public function register(): BelongsTo
    {
        return $this->belongsTo(PosRegister::class, 'pos_register_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function cashier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'opened_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    /**
     * @return HasMany<SalesOrder, $this>
     */
    public function orders(): HasMany
    {
        return $this->hasMany(SalesOrder::class);
    }

    /**
     * @return HasMany<SalesPayment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(SalesPayment::class);
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeOpen(Builder $query): Builder
    {
        return self::whereOpen($query);
    }

    /**
     * Sessions not yet closed; static so it also works on untyped builders (table filters).
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public static function whereOpen(Builder $query): Builder
    {
        return $query->whereNull('closed_at');
    }

    public function isOpen(): bool
    {
        return $this->closed_at === null;
    }

    /**
     * Money taken less money paid back in this session, by payment method.
     *
     * @return array<string, Money> method value => net amount
     */
    public function takingsByMethod(): array
    {
        return $this->takings ??= $this->payments()
            ->selectRaw('method, SUM(CASE WHEN kind = ? THEN amount ELSE -amount END) AS net', [PaymentKind::Payment->value])
            ->groupBy('method')
            ->orderBy('method')
            ->pluck('net', 'method')
            ->map(fn (mixed $net): Money => Money::ofMinor((int) $net, $this->currency))
            ->all();
    }

    /**
     * What should be in the drawer: the opening float plus net cash taken.
     */
    public function expectedCash(): Money
    {
        return $this->opening_cash->plus($this->takingsByMethod()[PaymentMethod::Cash->value] ?? Money::zero($this->currency));
    }

    /**
     * Counted − expected once closed: negative when cash is short.
     */
    public function cashDifference(): ?Money
    {
        return $this->counted_cash === null || $this->expected_cash === null ? null : $this->counted_cash->minus($this->expected_cash);
    }
}

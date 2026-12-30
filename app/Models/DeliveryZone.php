<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\RecordsActivity;
use App\Models\Concerns\Translatable;
use App\Support\Money\MoneyCast;
use Brick\Money\Money;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * An area the online shop delivers to, and what that costs.
 *
 * @property int $id
 * @property int $company_id
 * @property string $name
 * @property Money $charge
 * @property Money|null $free_from no charge from this much of goods (after discount, with tax)
 * @property int $position
 * @property bool $is_active
 */
#[Fillable(['name', 'charge', 'free_from', 'position', 'is_active'])]
class DeliveryZone extends Model
{
    use BelongsToCompany, RecordsActivity, Translatable;

    /**
     * @var list<string>
     */
    public array $translatable = ['name'];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'charge' => 0,
        'free_from' => null,
        'position' => 0,
        'is_active' => true,
    ];

    protected function casts(): array
    {
        return [
            'charge' => MoneyCast::class,
            'free_from' => MoneyCast::class,
            'position' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Those to choose from, in order.
     *
     * @param  Builder<DeliveryZone>  $query
     */
    public function scopeServed(Builder $query): void
    {
        $query->where('is_active', true)->orderBy('position')->orderBy('id');
    }

    /**
     * What delivering this much of goods costs.
     */
    public function chargeFor(Money $goods): Money
    {
        return $this->free_from !== null && $goods->isGreaterThanOrEqualTo($this->free_from)
            ? Money::zero($this->charge->getCurrency())
            : $this->charge;
    }
}

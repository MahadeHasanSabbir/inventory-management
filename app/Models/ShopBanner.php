<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasImages;
use App\Models\Concerns\RecordsActivity;
use App\Models\Concerns\Translatable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A picture with a message at the top of the online shop's home page.
 *
 * @property int $id
 * @property int $company_id
 * @property string $title
 * @property string|null $text
 * @property string|null $button
 * @property string|null $image_path
 * @property string|null $link a path within the shop, or an https address
 * @property int $position
 * @property bool $is_active
 * @property Carbon|null $starts_at
 * @property Carbon|null $ends_at
 */
#[Fillable(['title', 'text', 'button', 'image_path', 'link', 'position', 'is_active', 'starts_at', 'ends_at'])]
class ShopBanner extends Model
{
    use BelongsToCompany, HasImages, RecordsActivity, Translatable;

    /**
     * @var list<string>
     */
    public array $translatable = ['title', 'text', 'button'];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'text' => null,
        'button' => null,
        'image_path' => null,
        'link' => null,
        'position' => 0,
        'is_active' => true,
        'starts_at' => null,
        'ends_at' => null,
    ];

    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'is_active' => 'boolean',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
        ];
    }

    /**
     * Those to show now, in order.
     *
     * @param  Builder<ShopBanner>  $query
     */
    public function scopeShowing(Builder $query): void
    {
        $query->where('is_active', true)
            ->where(fn (Builder $query) => $query->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn (Builder $query) => $query->whereNull('ends_at')->orWhere('ends_at', '>', now()))
            ->orderBy('position')
            ->orderBy('id');
    }
}

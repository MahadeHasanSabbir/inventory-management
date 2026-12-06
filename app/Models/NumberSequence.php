<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Support\Tenancy\CurrentCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Gap-free document numbers per company, e.g. ADJ-000001.
 *
 * @property int $id
 * @property int $company_id
 * @property string $key
 * @property int $last_number
 */
#[Fillable(['key', 'last_number'])]
class NumberSequence extends Model
{
    use BelongsToCompany;

    protected function casts(): array
    {
        return [
            'last_number' => 'integer',
        ];
    }

    /**
     * Take the next number. Holds a row lock until the surrounding transaction ends.
     */
    public static function next(string $key, string $prefix, int $digits = 6): string
    {
        return DB::transaction(function () use ($key, $prefix, $digits): string {
            static::query()->insertOrIgnore([
                'company_id' => app(CurrentCompany::class)->require()->getKey(),
                'key' => $key,
                'last_number' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $sequence = static::query()->where('key', $key)->lockForUpdate()->firstOrFail();
            $sequence->increment('last_number');

            return $prefix.str_pad((string) $sequence->last_number, $digits, '0', STR_PAD_LEFT);
        });
    }
}

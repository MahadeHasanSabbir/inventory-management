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
            // One statement, which takes the exclusive lock at once. An insert that finds the row takes
            // a shared lock, and two transactions that both want more than that deadlock.
            static::query()->upsert(
                ['company_id' => app(CurrentCompany::class)->require()->getKey(), 'key' => $key, 'last_number' => 1],
                ['company_id', 'key'],
                ['last_number' => DB::raw('last_number + 1')],
            );

            $number = static::query()->where('key', $key)->lockForUpdate()->firstOrFail()->last_number;

            return $prefix.str_pad((string) $number, $digits, '0', STR_PAD_LEFT);
        });
    }
}

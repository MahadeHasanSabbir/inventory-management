<?php

namespace App\Filament\Support;

use Filament\Forms\Components\DatePicker;
use Filament\Tables\Filters\Filter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * A from/until date filter on a timestamp column, for either panel. Compares
 * the column against day boundaries (not DATE(column)) so its index is used.
 */
final class DateRangeFilter
{
    public static function make(string $label, string $column = 'created_at'): Filter
    {
        return Filter::make('date')
            ->schema([
                DatePicker::make('from')->label($label.' ≥'),
                DatePicker::make('until')->label($label.' ≤'),
            ])
            ->query(fn (Builder $query, array $data) => $query
                ->when($data['from'] ?? null, fn (Builder $query, string $date) => $query->where($column, '>=', Carbon::parse($date)->startOfDay()))
                ->when($data['until'] ?? null, fn (Builder $query, string $date) => $query->where($column, '<', Carbon::parse($date)->addDay()->startOfDay())));
    }
}

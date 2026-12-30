<?php

namespace App\Filament\App\Support;

use App\Models\Customer;
use Filament\Forms\Components\Select;
use Illuminate\Database\Eloquent\Builder;

final class CustomerSelect
{
    /**
     * Active customers, searched by name, phone or code, not listed: a shop
     * can have thousands. Empty means a walk-in customer.
     */
    public static function make(string $name = 'customer_id'): Select
    {
        return Select::make($name)
            ->label(__('sales.customer'))
            ->placeholder(__('sales.walk_in'))
            ->searchable()
            ->getSearchResultsUsing(fn (string $search): array => Customer::query()
                ->where('is_active', true)
                ->where(fn (Builder $query) => $query
                    ->where('name', 'like', '%'.addcslashes($search, '%_\\').'%')
                    ->orWhere('code', $search)
                    ->orWhere('phone', 'like', '%'.addcslashes($search, '%_\\').'%'))
                ->orderBy('name')
                ->limit(50)
                ->get()
                ->mapWithKeys(fn (Customer $customer): array => [$customer->id => $customer->label()])
                ->all())
            ->getOptionLabelUsing(fn (mixed $value): ?string => blank($value) ? null : Customer::query()->find($value)?->label());
    }
}

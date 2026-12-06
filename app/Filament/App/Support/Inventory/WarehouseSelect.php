<?php

namespace App\Filament\App\Support\Inventory;

use App\Models\Warehouse;
use Filament\Forms\Components\Select;

final class WarehouseSelect
{
    /**
     * Active warehouses, defaulting to the company's default one.
     */
    public static function make(string $name = 'warehouse_id', ?string $label = null, bool $withDefault = true): Select
    {
        return Select::make($name)
            ->label($label ?? __('inventory.fields.warehouse'))
            ->options(fn (): array => Warehouse::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all())
            ->default(fn (): ?int => $withDefault ? Warehouse::default()?->id : null)
            ->required()
            ->native(false);
    }
}

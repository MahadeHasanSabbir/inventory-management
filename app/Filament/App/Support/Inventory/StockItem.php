<?php

namespace App\Filament\App\Support\Inventory;

use App\Enums\TrackingMode;
use App\Models\Batch;
use App\Models\ProductVariant;
use App\Models\Warehouse;
use Closure;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Database\Eloquent\Builder;

/**
 * Form pieces for picking stocked items and their batches, shared by the
 * adjustment, transfer and count screens.
 */
final class StockItem
{
    /**
     * Searchable by name (either language), SKU or an exact (scanned) barcode.
     *
     * @param  bool  $forSale  items on sale (active, stocked or not) instead of stocked items
     */
    public static function select(string $name = 'product_variant_id', bool $forSale = false): Select
    {
        return Select::make($name)
            ->label(__('inventory.fields.item'))
            ->searchable()
            ->required()
            ->live()
            ->getSearchResultsUsing(fn (string $search): array => self::search($search, $forSale))
            ->getOptionLabelUsing(fn ($value): ?string => self::label(self::variant($value)));
    }

    /**
     * @return array<int, string>
     */
    public static function search(string $search, bool $forSale = false): array
    {
        return ProductVariant::whereMatching(ProductVariant::query(), $search)
            ->with('product')
            ->when(
                $forSale,
                fn (Builder $query) => ProductVariant::whereSellable($query),
                fn (Builder $query) => $query->whereHas('product', fn (Builder $product) => $product->where('track_stock', true)),
            )
            ->orderBy('sku')
            ->limit(50)
            ->get()
            ->mapWithKeys(fn (ProductVariant $variant): array => [$variant->id => (string) self::label($variant)])
            ->all();
    }

    /**
     * Fractions only for items that allow them (as stock operations will require).
     */
    public static function wholeUnitsRule(mixed $variantId): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($variantId): void {
            $variant = self::variant($variantId);

            if ($variant === null || ! is_numeric($value) || floor((float) $value) === (float) $value) {
                return;
            }

            if (! $variant->allowsFractions()) {
                $fail(__('inventory.errors.whole_units', ['item' => $variant->displayName()]));
            }
        };
    }

    public static function label(?ProductVariant $variant): ?string
    {
        return $variant === null ? null : "{$variant->displayName()} · {$variant->sku}";
    }

    /**
     * The variant picked in a form row, memoised for the request.
     */
    public static function variant(mixed $id): ?ProductVariant
    {
        if (blank($id) || ! is_numeric($id)) {
            return null;
        }

        $id = (int) $id;

        return once(fn (): ?ProductVariant => ProductVariant::query()->with(['product.unit', 'product.taxRate'])->find($id));
    }

    public static function trackingOf(mixed $id): ?TrackingMode
    {
        return self::variant($id)?->product->tracking_mode;
    }

    /**
     * Whether the row's item uses the given tracking mode (for visible()).
     */
    public static function tracks(TrackingMode $mode, string $field = 'product_variant_id'): Closure
    {
        return fn (Get $get): bool => self::trackingOf($get($field)) === $mode;
    }

    /**
     * Batches of the row's item, soonest expiry first; optionally only those with stock in a warehouse.
     *
     * @param  mixed  $inWarehouse  a warehouse id (as picked in the form), or empty for all
     * @return array<int, string>
     */
    public static function batchOptions(mixed $variantId, mixed $inWarehouse = null): array
    {
        if (self::trackingOf($variantId) !== TrackingMode::Batch) {
            return [];
        }

        return Batch::query()
            ->where('product_variant_id', $variantId)
            ->when(filled($inWarehouse), fn (Builder $query) => $query->whereHas('stockLevels', fn (Builder $level) => $level
                ->where('warehouse_id', $inWarehouse)
                ->where('on_hand', '>', 0)))
            ->orderByRaw('expires_on IS NULL')
            ->orderBy('expires_on')
            ->get()
            ->mapWithKeys(fn (Batch $batch): array => [$batch->id => $batch->label()])
            ->all();
    }
}

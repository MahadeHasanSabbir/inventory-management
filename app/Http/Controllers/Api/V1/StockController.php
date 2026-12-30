<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Api\ApiExamples;
use App\Http\Api\AvailabilityData;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StockCheckRequest;
use App\Models\ProductVariant;
use App\Models\Warehouse;
use App\Services\Inventory\SellableStock;
use App\Support\Inventory\Quantity;
use Brick\Math\BigDecimal;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Knuckles\Scribe\Attributes\Group;
use Knuckles\Scribe\Attributes\Response;
use Knuckles\Scribe\Attributes\UrlParam;

#[Group('Stock', 'What can be sold now: available stock (on hand less reserved) in active warehouses, without expired lots. Needs the `stock:read` ability.')]
class StockController extends Controller
{
    /**
     * Variant availability
     *
     * Sellable stock of one variant, in total and per active warehouse. `availability` is null
     * when the item's stock is not tracked (it is always available).
     */
    #[UrlParam('variant_id', 'integer', 'The variant id.', example: ''.ApiExamples::VARIANT_ID)]
    #[Response(['data' => ['variant_id' => ApiExamples::VARIANT_ID, 'sku' => ApiExamples::VARIANT_SKU, 'track_stock' => true, 'availability' => ['total' => '21.000', 'warehouses' => [['id' => 1, 'code' => 'MAIN', 'name' => 'Main warehouse', 'available' => '21.000']]]]])]
    public function availability(ProductVariant $variant): JsonResponse
    {
        $variant->load('product');
        $data = AvailabilityData::for([$variant->id]);

        return response()->json(['data' => [
            'variant_id' => $variant->id,
            'sku' => $variant->sku,
            'track_stock' => $variant->product->track_stock,
            'availability' => $variant->product->track_stock ? $data->forVariant($variant->id) : null,
        ]]);
    }

    /**
     * Check a cart
     *
     * Whether each line can be ordered now from one warehouse (`warehouse_id`, else the default
     * warehouse, which is where API orders ship from). Nothing is reserved: stock can still run
     * out before the order is placed. A line's `reason` is `not_found`, `not_sellable`
     * (inactive or deleted) or `insufficient`.
     */
    #[Response(['data' => ['ok' => false, 'warehouse' => ['id' => 1, 'code' => 'MAIN'], 'items' => [
        ['variant_id' => ApiExamples::VARIANT_ID, 'sku' => ApiExamples::VARIANT_SKU, 'requested' => '2.000', 'available' => '21.000', 'ok' => true, 'reason' => null],
        ['variant_id' => 3, 'sku' => ApiExamples::OTHER_SKU, 'requested' => '50.000', 'available' => '16.000', 'ok' => false, 'reason' => 'insufficient'],
    ]]])]
    public function check(StockCheckRequest $request, SellableStock $stock): JsonResponse
    {
        $warehouse = Warehouse::activeOrDefault($request->integer('warehouse_id') ?: null)
            ?? throw ValidationException::withMessages(['warehouse_id' => __('api.errors.unknown_warehouse')]);

        $lines = $request->lines();
        // Deleted ones included, to report them as not sellable.
        $variants = ProductVariant::forLines($lines, withTrashed: true);
        $available = $stock->totals(array_map(fn (ProductVariant $variant): int => $variant->id, array_filter($variants)), $warehouse->id);

        $items = [];

        foreach ($lines as $index => $line) {
            $variant = $variants[$index];
            $requested = BigDecimal::of((string) $line['quantity'])->toScale(Quantity::SCALE);

            $reason = match (true) {
                $variant === null => 'not_found',
                ! $variant->isSellable() => 'not_sellable',
                $variant->product->track_stock && $available[$variant->id]->isLessThan($requested) => 'insufficient',
                default => null,
            };

            $items[] = [
                'variant_id' => $variant?->id,
                'sku' => $variant->sku ?? ($line['sku'] ?? null),
                'requested' => (string) $requested,
                'available' => $variant !== null && $variant->product->track_stock ? (string) $available[$variant->id] : null,
                'ok' => $reason === null,
                'reason' => $reason,
            ];
        }

        return response()->json(['data' => [
            'ok' => collect($items)->every(fn (array $item): bool => $item['ok']),
            'warehouse' => ['id' => $warehouse->id, 'code' => $warehouse->code],
            'items' => $items,
        ]]);
    }
}

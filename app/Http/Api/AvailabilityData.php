<?php

namespace App\Http\Api;

use App\Models\Warehouse;
use App\Services\Inventory\SellableStock;
use App\Support\Inventory\Quantity;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;

/**
 * Sellable stock for the variants in a response, read in one query and kept
 * on the request for the resources that print it.
 */
final readonly class AvailabilityData
{
    private const string ATTRIBUTE = 'api.availability';

    /**
     * @param  array<int, array<int, BigDecimal>>  $byWarehouse
     * @param  Collection<int, Warehouse>  $warehouses
     */
    private function __construct(private array $byWarehouse, private Collection $warehouses) {}

    /**
     * @param  iterable<int>  $variantIds
     */
    public static function for(iterable $variantIds): self
    {
        $stock = app(SellableStock::class);

        return new self($stock->byWarehouse($variantIds), $stock->warehouses());
    }

    /**
     * Read and keep it on the request for the resources.
     *
     * @param  iterable<int>  $variantIds
     */
    public static function load(Request $request, iterable $variantIds): self
    {
        $data = self::for($variantIds);
        $request->attributes->set(self::ATTRIBUTE, $data);

        return $data;
    }

    public static function of(Request $request): ?self
    {
        $data = $request->attributes->get(self::ATTRIBUTE);

        return $data instanceof self ? $data : null;
    }

    /**
     * {"total": "12.000", "warehouses": [{"id", "code", "name", "available"}]}, every active warehouse listed.
     *
     * @return array{total: string, warehouses: list<array{id: int, code: string, name: string, available: string}>}
     */
    public function forVariant(int $variantId): array
    {
        $levels = $this->byWarehouse[$variantId] ?? [];
        $total = BigDecimal::zero()->toScale(Quantity::SCALE);
        $warehouses = [];

        foreach ($this->warehouses as $warehouse) {
            $available = $levels[$warehouse->id] ?? BigDecimal::zero()->toScale(Quantity::SCALE);
            $total = $total->plus($available);
            $warehouses[] = ['id' => $warehouse->id, 'code' => $warehouse->code, 'name' => $warehouse->name, 'available' => (string) $available];
        }

        return ['total' => (string) $total, 'warehouses' => $warehouses];
    }
}

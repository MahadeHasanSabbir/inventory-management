<?php

namespace Database\Seeders;

use App\Actions\Inventory\DispatchStockTransfer;
use App\Actions\Inventory\PostStockAdjustment;
use App\Enums\AdjustmentReason;
use App\Models\ProductVariant;
use App\Models\StockAdjustment;
use App\Models\StockTransfer;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Database\Seeder;

/**
 * Stock for the demo catalog: two warehouses, posted opening stock (with
 * batches and serials) and a transfer on its way. Run after DemoCatalogSeeder,
 * inside the company context, with the acting user.
 */
class DemoInventorySeeder extends Seeder
{
    public function __construct(private readonly ?User $user = null) {}

    public function run(): void
    {
        $user = $this->user ?? User::query()->firstOrFail();

        // MAIN may already exist (registration and the default-warehouse migration create it).
        $main = Warehouse::query()->updateOrCreate(['code' => 'MAIN'], ['name' => 'Main warehouse', 'address' => 'Tejgaon, Dhaka']);
        $shop = Warehouse::query()->firstOrCreate(['code' => 'SHOP1'], ['name' => 'Gulshan shop', 'address' => 'Gulshan 1, Dhaka']);

        $variant = fn (string $sku): ProductVariant => ProductVariant::query()->where('sku', $sku)->sole();

        // forceCreate: created_by is set by the app from the signed-in user, which a seeder has not.
        $opening = StockAdjustment::query()->forceCreate([
            'warehouse_id' => $main->id,
            'reason' => AdjustmentReason::Opening,
            'note' => 'Opening stock',
            'created_by' => $user->id,
        ]);

        $opening->lines()->createMany([
            ['product_variant_id' => $variant('RICE-CHINI')->id, 'quantity' => '30', 'unit_cost' => '128', 'lot_number' => 'RC-2026-11', 'expires_on' => today()->addDays(20)->toDateString()],
            ['product_variant_id' => $variant('RICE-CHINI')->id, 'quantity' => '40', 'unit_cost' => '132', 'lot_number' => 'RC-2027-02', 'expires_on' => today()->addMonths(8)->toDateString()],
            ['product_variant_id' => $variant('TEA-200G')->id, 'quantity' => '40', 'unit_cost' => '90'],
            ['product_variant_id' => $variant('TEA-400G')->id, 'quantity' => '25', 'unit_cost' => '170'],
            ['product_variant_id' => $variant('PHONE-X1-BLK')->id, 'quantity' => '3', 'unit_cost' => '15000', 'serials' => ['356938035643801', '356938035643802', '356938035643803']],
        ]);

        app(PostStockAdjustment::class)($opening, $user);

        $transfer = StockTransfer::query()->forceCreate([
            'from_warehouse_id' => $main->id,
            'to_warehouse_id' => $shop->id,
            'note' => 'Weekly shop refill',
            'created_by' => $user->id,
        ]);

        $transfer->lines()->createMany([
            ['product_variant_id' => $variant('TEA-200G')->id, 'quantity' => '10'],
            ['product_variant_id' => $variant('PHONE-X1-BLK')->id, 'quantity' => '1', 'serials' => ['356938035643801']],
        ]);

        app(DispatchStockTransfer::class)($transfer, $user);
    }
}

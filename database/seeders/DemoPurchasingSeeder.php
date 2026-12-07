<?php

namespace Database\Seeders;

use App\Actions\Purchasing\PlacePurchaseOrder;
use App\Actions\Purchasing\ReceivePurchaseOrder;
use App\Models\ProductVariant;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Database\Seeder;

/**
 * Suppliers and orders for the demo catalog: a local order partly received
 * (one lot of rice arrived), an order in dollars waiting for phones, and a
 * draft. Run after DemoInventorySeeder, inside the company context, as the
 * acting user.
 */
class DemoPurchasingSeeder extends Seeder
{
    public function __construct(private readonly ?User $user = null) {}

    public function run(): void
    {
        $user = $this->user ?? User::query()->firstOrFail();
        $main = Warehouse::query()->where('code', 'MAIN')->sole();
        $variant = fn (string $sku): ProductVariant => ProductVariant::query()->where('sku', $sku)->sole();

        $grocer = Supplier::query()->create([
            'name' => 'Karim Wholesale',
            'code' => 'KARIM',
            'contact_name' => 'Abdul Karim',
            'phone' => '+880 1711-000000',
            'address' => 'Moulvibazar, Dhaka',
            'currency' => 'BDT',
            'lead_time_days' => 3,
        ]);

        $phones = Supplier::query()->create([
            'name' => 'Pearl River Electronics',
            'code' => 'PRE',
            'contact_name' => 'Li Wei',
            'email' => 'sales@example.com',
            'address' => 'Huaqiangbei, Shenzhen, China',
            'currency' => 'USD',
            'lead_time_days' => 21,
        ]);

        foreach (['RICE-CHINI', 'TEA-200G', 'TEA-400G'] as $sku) {
            $variant($sku)->update(['preferred_supplier_id' => $grocer->id]);
        }

        $variant('PHONE-X1-BLK')->update(['preferred_supplier_id' => $phones->id]);

        // forceCreate: created_by is set by the app from the signed-in user, which a seeder has not.
        $local = PurchaseOrder::query()->forceCreate([
            'supplier_id' => $grocer->id,
            'warehouse_id' => $main->id,
            'currency' => 'BDT',
            'ordered_on' => today()->subDays(4)->toDateString(),
            'expected_on' => today()->subDay()->toDateString(),
            'supplier_reference' => 'Q-2231',
            'created_by' => $user->id,
        ]);

        $rice = $local->items()->create(['product_variant_id' => $variant('RICE-CHINI')->id, 'quantity' => '50', 'unit_cost' => '126', 'tax_rate' => '0']);
        $local->items()->create(['product_variant_id' => $variant('TEA-200G')->id, 'quantity' => '24', 'unit_cost' => '88', 'tax_rate' => '5']);

        app(PlacePurchaseOrder::class)($local, $user);
        app(ReceivePurchaseOrder::class)($local, $user, ['supplier_reference' => 'DN-5530'], [
            ['purchase_order_item_id' => $rice->id, 'quantity' => '30', 'lot_number' => 'RC-2027-03', 'expires_on' => today()->addMonths(9)->toDateString()],
        ]);

        $imported = PurchaseOrder::query()->forceCreate([
            'supplier_id' => $phones->id,
            'warehouse_id' => $main->id,
            'currency' => 'USD',
            'exchange_rate' => '122',
            'ordered_on' => today()->subDays(10)->toDateString(),
            'expected_on' => today()->addDays(11)->toDateString(),
            'note' => 'Ship by sea, CIF Chattogram.',
            'created_by' => $user->id,
        ]);

        $imported->items()->create(['product_variant_id' => $variant('PHONE-X1-BLK')->id, 'quantity' => '10', 'unit_cost' => '118.50', 'tax_rate' => '0']);
        app(PlacePurchaseOrder::class)($imported, $user);

        $draft = PurchaseOrder::query()->forceCreate([
            'supplier_id' => $grocer->id,
            'warehouse_id' => $main->id,
            'currency' => 'BDT',
            'ordered_on' => today()->toDateString(),
            'created_by' => $user->id,
        ]);

        $draft->items()->create(['product_variant_id' => $variant('TEA-400G')->id, 'quantity' => '12', 'unit_cost' => '165', 'tax_rate' => '5']);
        $draft->recalculateTotals(); // placing does this for the others
    }
}

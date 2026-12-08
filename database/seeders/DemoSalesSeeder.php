<?php

namespace Database\Seeders;

use App\Actions\Sales\ConfirmSalesOrder;
use App\Actions\Sales\FulfilSalesOrder;
use App\Actions\Sales\RecordSalesPayment;
use App\Actions\Sales\ReturnSalesOrder;
use App\Enums\PaymentKind;
use App\Enums\PaymentMethod;
use App\Models\Customer;
use App\Models\ProductVariant;
use App\Models\SalesOrder;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Database\Seeder;

/**
 * Customers and orders for the demo catalog: one shipped and paid, one
 * shipped, part paid and with a return, one confirmed (its stock reserved)
 * and a draft. Run after DemoPurchasingSeeder, inside the company context,
 * as the acting user.
 */
class DemoSalesSeeder extends Seeder
{
    public function __construct(private readonly ?User $user = null) {}

    public function run(): void
    {
        $user = $this->user ?? User::query()->firstOrFail();
        $main = Warehouse::query()->where('code', 'MAIN')->sole();
        $variant = fn (string $sku): ProductVariant => ProductVariant::query()->where('sku', $sku)->sole();

        $store = Customer::query()->create([
            'name' => 'Rahim General Store',
            'code' => 'RAHIM',
            'contact_name' => 'Abdur Rahim',
            'phone' => '+880 1812-000000',
            'address' => 'Section 10, Mirpur, Dhaka',
            'currency' => 'BDT',
            'payment_terms_days' => 15,
        ]);

        $retail = Customer::query()->create([
            'name' => 'Sadia Enterprise',
            'code' => 'SADIA',
            'phone' => '+880 1913-000000',
            'address' => 'Agrabad, Chattogram',
            'currency' => 'BDT',
        ]);

        $order = function (Customer $customer, array $lines, int $daysAgo) use ($main, $user, $variant): SalesOrder {
            // forceCreate: created_by is set by the app from the signed-in user, which a seeder has not.
            $order = SalesOrder::query()->forceCreate([
                'customer_id' => $customer->id,
                'warehouse_id' => $main->id,
                'currency' => 'BDT',
                'ordered_on' => today()->subDays($daysAgo)->toDateString(),
                'created_by' => $user->id,
            ]);

            foreach ($lines as [$sku, $quantity, $price, $discount, $tax]) {
                $order->items()->create([
                    'product_variant_id' => $variant($sku)->id,
                    'quantity' => $quantity,
                    'unit_price' => $price,
                    'discount_rate' => $discount,
                    'tax_rate' => $tax,
                ]);
            }

            $order->recalculateTotals(); // confirming does this for the others

            return $order;
        };

        // Shipped and paid by mobile wallet: completed.
        $paid = $order($store, [['RICE-CHINI', '10', '160', '0', '0'], ['TEA-200G', '5', '120', '0', '5']], 6);
        app(ConfirmSalesOrder::class)($paid, $user);
        app(FulfilSalesOrder::class)($paid, $user);
        app(RecordSalesPayment::class)($paid, $user, PaymentKind::Payment, [
            'amount' => (string) $paid->fresh()->total->getAmount(), 'method' => PaymentMethod::Mobile, 'reference' => 'BKASH-8F3K2', 'paid_on' => today()->subDays(5)->toDateString(),
        ]);

        // Shipped, part paid, and a box of tea came back.
        $partly = $order($retail, [['PHONE-X1-BLK', '1', '18500', '0', '0'], ['TEA-400G', '4', '230', '5', '0']], 3);
        app(ConfirmSalesOrder::class)($partly, $user);
        $phoneLine = $partly->items()->where('product_variant_id', $variant('PHONE-X1-BLK')->id)->sole();
        app(FulfilSalesOrder::class)($partly, $user, [$phoneLine->id => ['356938035643802']]);
        app(RecordSalesPayment::class)($partly, $user, PaymentKind::Payment, ['amount' => '10000', 'method' => PaymentMethod::Cash]);
        app(ReturnSalesOrder::class)($partly, $user, ['note' => 'Box arrived crushed; resealed and resold.'], [
            ['sales_order_item_id' => $partly->items()->where('product_variant_id', $variant('TEA-400G')->id)->sole()->id, 'quantity' => '1'],
        ]);

        // Confirmed: its stock is reserved until it ships.
        app(ConfirmSalesOrder::class)($order($store, [['TEA-400G', '6', '230', '0', '0']], 1), $user);

        $order($retail, [['RICE-CHINI', '5', '160', '0', '0']], 0);
    }
}

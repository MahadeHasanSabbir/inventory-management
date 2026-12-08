<?php

namespace Database\Seeders;

use App\Actions\Pos\ClosePosSession;
use App\Actions\Pos\CompletePosSale;
use App\Actions\Pos\OpenPosSession;
use App\Enums\PaymentMethod;
use App\Models\PosRegister;
use App\Models\ProductVariant;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Database\Seeder;

/**
 * A till selling from the main warehouse, and one finished shift by the
 * cashier: rice for cash and tea by card, the drawer counted and balanced.
 * Run after DemoSalesSeeder, inside the company context.
 */
class DemoPosSeeder extends Seeder
{
    public function __construct(private readonly User $cashier) {}

    public function run(): void
    {
        $register = PosRegister::query()->create([
            'name' => 'Front till',
            'warehouse_id' => Warehouse::query()->where('code', 'MAIN')->sole()->id,
            'receipt_footer' => "Goods can be exchanged within 7 days with this receipt.\nএই রসিদসহ ৭ দিনের মধ্যে পণ্য বদলানো যাবে।",
        ]);

        $variant = fn (string $sku): int => ProductVariant::query()->where('sku', $sku)->sole()->id;
        $session = app(OpenPosSession::class)($register, $this->cashier, '1000');
        $sell = app(CompletePosSale::class);

        // 2 kg rice at 160 (no VAT).
        $sell($session, $this->cashier, [['variant_id' => $variant('RICE-CHINI'), 'quantity' => '2']], [
            ['method' => PaymentMethod::Cash, 'amount' => '320', 'tendered' => '500'],
        ]);

        // 2 × 200 g tea at 120 plus 15% VAT.
        $sell($session, $this->cashier, [['variant_id' => $variant('TEA-200G'), 'quantity' => '2']], [
            ['method' => PaymentMethod::Card, 'amount' => '276', 'reference' => 'VISA-4417'],
        ]);

        app(ClosePosSession::class)($session, $this->cashier, '1320');
    }
}

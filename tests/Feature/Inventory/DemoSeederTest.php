<?php

use App\Enums\PurchaseOrderStatus;
use App\Enums\TransferStatus;
use App\Models\Company;
use App\Models\PurchaseOrder;
use App\Models\StockLevel;
use App\Models\StockTransfer;
use App\Models\Warehouse;
use Database\Seeders\DatabaseSeeder;

it('seeds a demo company with stock, batches, serials, a transfer in transit and purchase orders', function () {
    $this->seed(DatabaseSeeder::class);

    $demo = Company::query()->where('name', 'Demo Traders')->sole();
    $acme = Company::query()->where('name', 'Acme Global')->sole();

    useCompany($demo);

    expect(Warehouse::query()->pluck('code')->sort()->values()->all())->toBe(['MAIN', 'SHOP1'])
        // 70 rice opening + 30 rice received + 30 + 25 tea + 2 phones (10 tea and 1 phone in transit)
        ->and(StockLevel::query()->sum('on_hand'))->toEqual(157)
        ->and(StockTransfer::query()->sole()->status)->toBe(TransferStatus::InTransit)
        ->and(PurchaseOrder::query()->orderBy('id')->pluck('status')->all())->toBe([
            PurchaseOrderStatus::PartiallyReceived, PurchaseOrderStatus::Ordered, PurchaseOrderStatus::Draft,
        ]);

    useCompany($acme);
    expect(Warehouse::query()->sole()->is_default)->toBeTrue();
});

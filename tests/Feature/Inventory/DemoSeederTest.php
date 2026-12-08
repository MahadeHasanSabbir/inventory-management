<?php

use App\Enums\PaymentStatus;
use App\Enums\PurchaseOrderStatus;
use App\Enums\SalesOrderStatus;
use App\Enums\TransferStatus;
use App\Models\Company;
use App\Models\PosSession;
use App\Models\ProductVariant;
use App\Models\PurchaseOrder;
use App\Models\SalesOrder;
use App\Models\StockLevel;
use App\Models\StockTransfer;
use App\Models\VariantMetric;
use App\Models\Warehouse;
use Database\Seeders\DatabaseSeeder;

it('seeds a demo company with stock, batches, serials, a transfer in transit, purchase and sales orders', function () {
    $this->seed(DatabaseSeeder::class);

    $demo = Company::query()->where('name', 'Demo Traders')->sole();
    $acme = Company::query()->where('name', 'Acme Global')->sole();

    useCompany($demo);

    expect(Warehouse::query()->pluck('code')->sort()->values()->all())->toBe(['MAIN', 'SHOP1'])
        // 70 rice opening + 30 rice received + 30 + 25 tea + 2 phones (10 tea and 1 phone in transit),
        // less 10 rice, 5 + 4 tea and a phone sold, plus 1 tea returned, less 2 rice and 2 tea sold at the till
        ->and(StockLevel::query()->sum('on_hand'))->toEqual(134)
        ->and(StockLevel::query()->sum('reserved'))->toEqual(6)
        ->and(StockTransfer::query()->sole()->status)->toBe(TransferStatus::InTransit)
        ->and(PurchaseOrder::query()->orderBy('id')->pluck('status')->all())->toBe([
            PurchaseOrderStatus::PartiallyReceived, PurchaseOrderStatus::Ordered, PurchaseOrderStatus::Draft,
        ])
        ->and(SalesOrder::query()->orderBy('id')->pluck('status')->all())->toBe([
            SalesOrderStatus::Completed, SalesOrderStatus::Fulfilled, SalesOrderStatus::Confirmed, SalesOrderStatus::Draft,
            SalesOrderStatus::Completed, SalesOrderStatus::Completed,
        ])
        ->and(SalesOrder::query()->orderBy('id')->pluck('payment_status')->all())->toBe([
            PaymentStatus::Paid, PaymentStatus::Partial, PaymentStatus::Unpaid, PaymentStatus::Unpaid,
            PaymentStatus::Paid, PaymentStatus::Paid,
        ])
        ->and(PosSession::query()->sole()->cashDifference()?->isZero())->toBeTrue()
        // Every stocked item on sale has a forecast, ready for the reorder page.
        ->and(VariantMetric::query()->count())->toBe(ProductVariant::query()->whereHas('product', fn ($product) => $product->where('track_stock', true))->count());

    useCompany($acme);
    expect(Warehouse::query()->sole()->is_default)->toBeTrue();
});

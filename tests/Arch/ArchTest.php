<?php

use App\Models\Activity;
use App\Models\BlockedIp;
use App\Models\Company;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\RecordsActivity;
use App\Models\Concerns\ScopedToCompany;
use App\Models\Concerns\WrittenByStockService;
use App\Models\FailedJob;
use App\Models\GoodsReceiptItem;
use App\Models\ImageRendition;
use App\Models\Lead;
use App\Models\LoginEvent;
use App\Models\NumberSequence;
use App\Models\ProductSlug;
use App\Models\SalesOrderItemAllocation;
use App\Models\SerialNumber;
use App\Models\ShopCouponUse;
use App\Models\StockCountLine;
use App\Models\StockLevel;
use App\Models\StockMovement;
use App\Models\StockReservation;
use App\Models\SystemSample;
use App\Models\User;
use App\Models\VariantMetric;
use App\Models\WebhookDelivery;
use App\Services\Inventory\StockService;
use App\Services\Inventory\StockWriteGuard;

arch('tenant models are scoped to a company')
    ->expect('App\Models')
    ->classes()
    ->toUseTrait(BelongsToCompany::class)
    ->ignoring([
        // Platform-level models; access is checked through membership instead.
        Company::class,
        User::class,
        // Sign-ins happen before any company is chosen; leads come from the public site.
        LoginEvent::class,
        Lead::class,
        // The platform's own security and health.
        BlockedIp::class,
        FailedJob::class,
        SystemSample::class,
        // Scoped for reads, but filed under its subject's company (see the model).
        Activity::class,
    ]);

arch('the activity log is scoped to a company for reads')
    ->expect(Activity::class)
    ->toUseTrait(ScopedToCompany::class);

arch('tenant records keep an audit trail')
    ->expect('App\Models')
    ->classes()
    ->toUseTrait(RecordsActivity::class)
    ->ignoring([
        Activity::class,
        Lead::class,
        LoginEvent::class,
        User::class,
        // Platform data; blocks keep who made them.
        BlockedIp::class,
        FailedJob::class,
        SystemSample::class,
        // Stock state: the stock ledger (stock_movements) is its history.
        StockLevel::class,
        StockMovement::class,
        StockReservation::class,
        SerialNumber::class,
        SalesOrderItemAllocation::class,
        // Created in bulk by posting a document, which is logged itself.
        GoodsReceiptItem::class,
        StockCountLine::class,
        // Derived or system bookkeeping, rewritten constantly.
        VariantMetric::class,
        NumberSequence::class,
        WebhookDelivery::class,
        ImageRendition::class,
        // Kept by Product, whose own trail has the slug change.
        ProductSlug::class,
        // Kept by the order.
        ShopCouponUse::class,
    ]);

arch('no debugging leftovers')
    ->expect(['dd', 'dump', 'ray', 'var_dump'])
    ->not->toBeUsed();

arch('actions do not depend on Filament')
    ->expect('App\Actions')
    ->not->toUse('Filament');

arch('only the stock service may write stock')
    ->expect(StockWriteGuard::class)
    ->toOnlyBeUsedIn([StockService::class, WrittenByStockService::class]);

arch('stock state models are guarded')
    ->expect([StockLevel::class, StockMovement::class, StockReservation::class, SerialNumber::class])
    ->toUseTrait(WrittenByStockService::class);

arch('the API does not depend on Filament')
    ->expect(['App\Http\Controllers\Api', 'App\Http\Resources', 'App\Http\Api', 'App\Webhooks'])
    ->not->toUse('Filament');

arch('API controllers stay thin: no direct database queries')
    ->expect('App\Http\Controllers\Api')
    ->not->toUse('Illuminate\Support\Facades\DB');

<?php

use App\Models\Company;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\WrittenByStockService;
use App\Models\SerialNumber;
use App\Models\StockLevel;
use App\Models\StockMovement;
use App\Models\StockReservation;
use App\Models\User;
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

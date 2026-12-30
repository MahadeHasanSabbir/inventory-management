<?php

namespace App\Filament\App\Resources\ShopCoupons\Pages;

use App\Filament\App\Resources\ShopCoupons\ShopCouponResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageShopCoupons extends ManageRecords
{
    protected static string $resource = ShopCouponResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}

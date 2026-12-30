<?php

namespace App\Filament\App\Resources\ShopBanners\Pages;

use App\Filament\App\Resources\ShopBanners\ShopBannerResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageShopBanners extends ManageRecords
{
    protected static string $resource = ShopBannerResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}

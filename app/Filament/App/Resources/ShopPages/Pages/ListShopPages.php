<?php

namespace App\Filament\App\Resources\ShopPages\Pages;

use App\Filament\App\Resources\ShopPages\ShopPageResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListShopPages extends ListRecords
{
    protected static string $resource = ShopPageResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}

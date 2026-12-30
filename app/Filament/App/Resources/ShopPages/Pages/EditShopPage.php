<?php

namespace App\Filament\App\Resources\ShopPages\Pages;

use App\Filament\App\Resources\ShopPages\ShopPageResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditShopPage extends EditRecord
{
    protected static string $resource = ShopPageResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}

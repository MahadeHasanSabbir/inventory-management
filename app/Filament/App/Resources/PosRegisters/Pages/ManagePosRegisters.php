<?php

namespace App\Filament\App\Resources\PosRegisters\Pages;

use App\Filament\App\Resources\PosRegisters\PosRegisterResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManagePosRegisters extends ManageRecords
{
    protected static string $resource = PosRegisterResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}

<?php

namespace App\Filament\App\Resources\SerialNumbers\Pages;

use App\Filament\App\Resources\SerialNumbers\SerialNumberResource;
use Filament\Resources\Pages\ListRecords;

class ListSerialNumbers extends ListRecords
{
    protected static string $resource = SerialNumberResource::class;
}

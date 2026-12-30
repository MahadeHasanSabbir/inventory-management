<?php

namespace App\Filament\App\Resources\ActivityLog\Pages;

use App\Filament\App\Resources\ActivityLog\ActivityResource;
use Filament\Resources\Pages\ListRecords;

class ListActivities extends ListRecords
{
    protected static string $resource = ActivityResource::class;
}

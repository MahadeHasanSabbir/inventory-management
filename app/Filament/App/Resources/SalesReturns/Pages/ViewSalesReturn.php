<?php

namespace App\Filament\App\Resources\SalesReturns\Pages;

use App\Filament\App\Resources\SalesReturns\SalesReturnResource;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Database\Eloquent\Model;

class ViewSalesReturn extends ViewRecord
{
    protected static string $resource = SalesReturnResource::class;

    protected function resolveRecord(int|string $key): Model
    {
        return parent::resolveRecord($key)->load(['salesOrder.customer', 'warehouse', 'creator', 'items.variant.product', 'items.batch']);
    }
}

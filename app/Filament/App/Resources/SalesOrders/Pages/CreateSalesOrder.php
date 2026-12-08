<?php

namespace App\Filament\App\Resources\SalesOrders\Pages;

use App\Filament\App\Resources\SalesOrders\SalesOrderResource;
use App\Models\SalesOrder;
use Filament\Resources\Pages\CreateRecord;

class CreateSalesOrder extends CreateRecord
{
    protected static string $resource = SalesOrderResource::class;

    protected function afterCreate(): void
    {
        // Once per save, after the repeater has written every line.
        $order = $this->getRecord();

        if ($order instanceof SalesOrder) {
            $order->recalculateTotals();
        }
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResourceUrl('view', ['record' => $this->getRecord()]);
    }
}

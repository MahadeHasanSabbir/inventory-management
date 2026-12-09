<?php

namespace App\Filament\Admin\Resources\BillingInvoices\Pages;

use App\Filament\Admin\Resources\BillingInvoices\BillingInvoiceResource;
use Filament\Resources\Pages\ListRecords;

class ListBillingInvoices extends ListRecords
{
    protected static string $resource = BillingInvoiceResource::class;
}

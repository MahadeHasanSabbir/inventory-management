<?php

namespace App\Filament\App\Resources\StockCounts\Pages;

use App\Filament\App\Resources\StockCounts\StockCountResource;
use App\Models\StockCount;
use Filament\Actions\Action;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;

class ViewStockCount extends ViewRecord
{
    protected static string $resource = StockCountResource::class;

    protected function resolveRecord(int|string $key): Model
    {
        return parent::resolveRecord($key)->load(['lines.variant.product', 'lines.batch']);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('count')
                ->label(__('inventory.count'))
                ->icon(Heroicon::OutlinedQrCode)
                ->url(fn (StockCount $record): string => $this->getResourceUrl('count', ['record' => $record]))
                ->visible(fn (StockCount $record): bool => StockCountResource::canEdit($record)),
        ];
    }
}

<?php

namespace App\Filament\App\Resources\StockCounts\Pages;

use App\Actions\Inventory\AddStockCountLines;
use App\Filament\App\Resources\StockCounts\StockCountResource;
use App\Models\StockCount;
use Filament\Resources\Pages\CreateRecord;

class CreateStockCount extends CreateRecord
{
    protected static string $resource = StockCountResource::class;

    protected function afterCreate(): void
    {
        /** @var StockCount $count */
        $count = $this->getRecord();

        if ($this->data['fill_lines'] ?? false) {
            app(AddStockCountLines::class)($count, filled($this->data['category_id'] ?? null) ? (int) $this->data['category_id'] : null);
        }
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResourceUrl('count', ['record' => $this->getRecord()]);
    }
}

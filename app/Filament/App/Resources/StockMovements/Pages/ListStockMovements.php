<?php

namespace App\Filament\App\Resources\StockMovements\Pages;

use App\Filament\App\Resources\StockMovements\StockMovementResource;
use App\Filament\App\Support\ExportAction;
use App\Filament\App\Support\Tenant;
use App\Models\StockMovement;
use App\Support\Reports\SpreadsheetExport;
use Filament\Resources\Pages\ListRecords;
use Generator;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ListStockMovements extends ListRecords
{
    protected static string $resource = StockMovementResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ExportAction::make(fn (string $format): StreamedResponse => SpreadsheetExport::download(
                'stock-history',
                $format,
                array_filter([
                    'date' => __('inventory.fields.date'),
                    'sku' => __('reports.fields.sku'),
                    'item' => __('inventory.fields.item'),
                    'lot' => __('inventory.fields.lot_number'),
                    'serial' => __('inventory.fields.serial'),
                    'warehouse' => __('inventory.fields.warehouse'),
                    'type' => __('inventory.fields.type'),
                    'quantity' => __('inventory.fields.change'),
                    'balance' => __('inventory.fields.balance'),
                    'unit_cost' => Tenant::seesCosts() ? __('inventory.fields.unit_cost') : null,
                    'reference' => __('inventory.fields.reference'),
                    'note' => __('reports.fields.note'),
                    'user' => __('inventory.fields.user'),
                ]),
                $this->exportRows(),
                ['quantity', 'balance', 'unit_cost'],
            )),
        ];
    }

    /**
     * The ledger as filtered on screen, in its order (the only sort is by
     * date, which is id order), read in chunks keyed on id so a long ledger
     * doesn't slow down with deep offsets.
     *
     * @return Generator<int, array<string, mixed>>
     */
    private function exportRows(): Generator
    {
        $query = $this->getFilteredTableQuery()?->with(['variant.product', 'warehouse', 'batch', 'serialNumber', 'user', 'reference']);
        $movements = match (true) {
            $query === null => [],
            $this->getTableSortDirection() === 'asc' => $query->lazyById(500),
            default => $query->lazyByIdDesc(500),
        };

        foreach ($movements as $movement) {
            if (! $movement instanceof StockMovement) {
                continue;
            }

            yield [
                'date' => $movement->created_at->toDateTimeString(),
                'sku' => $movement->variant->sku,
                'item' => $movement->variant->displayName(),
                'lot' => $movement->batch?->lot_number,
                'serial' => $movement->serialNumber?->serial,
                'warehouse' => $movement->warehouse->name,
                'type' => $movement->type->getLabel(),
                'quantity' => $movement->quantity,
                'balance' => $movement->balance_after,
                'unit_cost' => $movement->unit_cost,
                'reference' => $movement->reference?->getAttribute('number'),
                'note' => $movement->note,
                'user' => $movement->user?->name,
            ];
        }
    }
}

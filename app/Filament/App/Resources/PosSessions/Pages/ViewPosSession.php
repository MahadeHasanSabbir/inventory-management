<?php

namespace App\Filament\App\Resources\PosSessions\Pages;

use App\Filament\App\Resources\PosSessions\PosSessionResource;
use App\Models\PosSession;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Database\Eloquent\Model;

class ViewPosSession extends ViewRecord
{
    protected static string $resource = PosSessionResource::class;

    protected function resolveRecord(int|string $key): Model
    {
        return parent::resolveRecord($key)->load(['register', 'cashier', 'closer']);
    }

    protected function getHeaderActions(): array
    {
        return [
            // For a session the cashier left open; cashiers close their own at the till.
            PosSessionResource::closeAction(
                'close',
                fn (): ?PosSession => $this->record instanceof PosSession ? $this->record : null,
                function (): void {
                    $this->record = $this->resolveRecord($this->record->getKey());
                },
            )
                ->color('warning')
                ->authorize('close'),
        ];
    }
}

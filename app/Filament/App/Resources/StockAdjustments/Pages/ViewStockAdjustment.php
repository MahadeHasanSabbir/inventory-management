<?php

namespace App\Filament\App\Resources\StockAdjustments\Pages;

use App\Actions\Inventory\PostStockAdjustment;
use App\Filament\App\Resources\StockAdjustments\StockAdjustmentResource;
use App\Filament\App\Support\Inventory\StockActionRunner;
use App\Models\StockAdjustment;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;

class ViewStockAdjustment extends ViewRecord
{
    protected static string $resource = StockAdjustmentResource::class;

    protected function resolveRecord(int|string $key): Model
    {
        return parent::resolveRecord($key)->load(['lines.variant.product', 'lines.batch']);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('post')
                ->label(__('inventory.actions.post'))
                ->icon(Heroicon::OutlinedCheckCircle)
                ->color('success')
                ->requiresConfirmation()
                ->modalDescription(__('inventory.confirm.post_adjustment'))
                ->authorize('post')
                ->action(function (StockAdjustment $record, PostStockAdjustment $post): void {
                    /** @var User $user */
                    $user = auth()->user();

                    StockActionRunner::run(fn () => $post($record, $user), __('inventory.notifications.posted'));

                    $this->redirect($this->getResourceUrl('view', ['record' => $record]));
                }),
            EditAction::make(),
            DeleteAction::make(),
        ];
    }
}

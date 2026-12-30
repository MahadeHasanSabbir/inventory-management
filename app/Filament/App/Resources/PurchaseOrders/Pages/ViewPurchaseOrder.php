<?php

namespace App\Filament\App\Resources\PurchaseOrders\Pages;

use App\Actions\Purchasing\CancelPurchaseOrder;
use App\Actions\Purchasing\ClosePurchaseOrder;
use App\Actions\Purchasing\PlacePurchaseOrder;
use App\Filament\App\Resources\PurchaseOrders\PurchaseOrderResource;
use App\Filament\App\Support\DomainActionRunner;
use App\Filament\App\Support\Tenant;
use App\Http\Controllers\PurchaseOrderPdfController;
use App\Models\PurchaseOrder;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;

class ViewPurchaseOrder extends ViewRecord
{
    protected static string $resource = PurchaseOrderResource::class;

    protected function resolveRecord(int|string $key): Model
    {
        return parent::resolveRecord($key)->load(['supplier', 'warehouse', 'items.variant.product', 'receipts.warehouse']);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('place')
                ->label(__('purchasing.actions.place'))
                ->icon(Heroicon::OutlinedPaperAirplane)
                ->requiresConfirmation()
                ->modalDescription(__('purchasing.confirm.place'))
                ->authorize('place')
                ->action(fn (PurchaseOrder $record, PlacePurchaseOrder $place) => $this->runAndReload(
                    fn () => $place($record, Tenant::user()), __('purchasing.notifications.placed'),
                )),
            Action::make('receive')
                ->label(__('purchasing.actions.receive'))
                ->icon(Heroicon::OutlinedInboxArrowDown)
                ->color('success')
                ->authorize('receive')
                ->url(fn (PurchaseOrder $record): string => $this->getResourceUrl('receive', ['record' => $record])),
            Action::make('pdf')
                ->label(__('purchasing.actions.pdf'))
                ->icon(Heroicon::OutlinedDocumentArrowDown)
                ->color('gray')
                ->url(fn (PurchaseOrder $record): string => PurchaseOrderPdfController::url($record))
                ->openUrlInNewTab(),
            ActionGroup::make([
                Action::make('close')
                    ->label(__('purchasing.actions.close'))
                    ->icon(Heroicon::OutlinedLockClosed)
                    ->requiresConfirmation()
                    ->modalDescription(__('purchasing.confirm.close'))
                    ->authorize('close')
                    ->action(fn (PurchaseOrder $record, ClosePurchaseOrder $close) => $this->runAndReload(
                        fn () => $close($record, Tenant::user()), __('purchasing.notifications.closed'),
                    )),
                Action::make('cancel')
                    ->label(__('purchasing.actions.cancel'))
                    ->icon(Heroicon::OutlinedXCircle)
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalDescription(__('purchasing.confirm.cancel'))
                    ->authorize('cancel')
                    ->action(fn (PurchaseOrder $record, CancelPurchaseOrder $cancel) => $this->runAndReload(
                        fn () => $cancel($record, Tenant::user()), __('purchasing.notifications.cancelled'),
                    )),
                EditAction::make(),
                DeleteAction::make(),
            ]),
        ];
    }

    private function runAndReload(Closure $action, string $success): void
    {
        DomainActionRunner::run($action, $success);
        $this->redirect($this->getResourceUrl('view', ['record' => $this->getRecord()]));
    }
}

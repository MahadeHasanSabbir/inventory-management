<?php

namespace App\Filament\App\Resources\StockTransfers\Pages;

use App\Actions\Inventory\CancelStockTransfer;
use App\Actions\Inventory\DispatchStockTransfer;
use App\Actions\Inventory\ReceiveStockTransfer;
use App\Filament\App\Resources\StockTransfers\StockTransferResource;
use App\Filament\App\Support\Inventory\StockActionRunner;
use App\Filament\App\Support\Inventory\StockItem;
use App\Models\StockTransfer;
use App\Models\StockTransferLine;
use App\Models\User;
use App\Support\Inventory\Quantity;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Text;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;

class ViewStockTransfer extends ViewRecord
{
    protected static string $resource = StockTransferResource::class;

    protected function resolveRecord(int|string $key): Model
    {
        return parent::resolveRecord($key)->load(['lines.variant.product', 'lines.batch']);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('dispatch')
                ->label(__('inventory.actions.dispatch'))
                ->icon(Heroicon::OutlinedTruck)
                ->color('warning')
                ->requiresConfirmation()
                ->modalDescription(fn (StockTransfer $record): string => __('inventory.help.dispatch', ['warehouse' => $record->fromWarehouse->name]))
                ->authorize('dispatch')
                ->action(function (StockTransfer $record, DispatchStockTransfer $dispatch): void {
                    StockActionRunner::run(fn () => $dispatch($record, $this->user()), __('inventory.notifications.dispatched'));
                    $this->redirect($this->getResourceUrl('view', ['record' => $record]));
                }),
            Action::make('receive')
                ->label(__('inventory.actions.receive'))
                ->icon(Heroicon::OutlinedInboxArrowDown)
                ->color('success')
                ->authorize('receive')
                ->modalWidth('2xl')
                ->schema(fn (StockTransfer $record): array => [
                    Text::make(__('inventory.help.receive')),
                    ...$record->lines->map(fn (StockTransferLine $line) => $this->receiveField($line))->all(),
                ])
                ->action(function (array $data, StockTransfer $record, ReceiveStockTransfer $receive): void {
                    // Checkbox lists give the ticked serials per line id; quantities likewise.
                    $serials = [];

                    foreach ((array) ($data['serials'] ?? []) as $lineId => $ticked) {
                        $serials[(int) $lineId] = array_values(array_map(strval(...), (array) $ticked));
                    }

                    $received = [];

                    foreach ((array) ($data['received'] ?? []) as $lineId => $quantity) {
                        $received[(int) $lineId] = is_scalar($quantity) ? (string) $quantity : null;
                    }

                    StockActionRunner::run(
                        fn () => $receive($record, $this->user(), $received, $serials),
                        __('inventory.notifications.received', ['warehouse' => $record->toWarehouse->name]),
                    );
                    $this->redirect($this->getResourceUrl('view', ['record' => $record]));
                }),
            Action::make('cancel')
                ->label(__('inventory.actions.cancel'))
                ->color('danger')
                ->requiresConfirmation()
                ->modalDescription(__('inventory.confirm.cancel_transfer'))
                ->authorize('update')
                ->action(function (StockTransfer $record, CancelStockTransfer $cancel): void {
                    StockActionRunner::run(fn () => $cancel($record), __('inventory.notifications.cancelled'));
                    $this->redirect($this->getResourceUrl('view', ['record' => $record]));
                }),
            EditAction::make(),
            DeleteAction::make(),
        ];
    }

    private function receiveField(StockTransferLine $line): CheckboxList|TextInput
    {
        $label = StockItem::label($line->variant).($line->batch !== null ? ' · '.$line->batch->lot_number : '');

        if (($line->serials ?? []) !== []) {
            return CheckboxList::make("serials.{$line->id}")
                ->label($label)
                ->options(array_combine($line->serials, $line->serials))
                ->default($line->serials)
                ->bulkToggleable()
                ->columns(['default' => 1, 'sm' => 2]);
        }

        return TextInput::make("received.{$line->id}")
            ->label($label)
            ->helperText(__('inventory.fields.quantity').': '.Quantity::format($line->quantity))
            ->default(Quantity::format($line->quantity))
            ->required()
            ->inputMode('decimal')
            ->rule('numeric')
            ->minValue(0)
            ->maxValue((float) $line->quantity)
            ->rule('decimal:0,3');
    }

    private function user(): User
    {
        /** @var User $user */
        $user = auth()->user();

        return $user;
    }
}

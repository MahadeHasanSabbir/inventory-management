<?php

namespace App\Filament\App\Resources\SalesOrders\Pages;

use App\Actions\Sales\CancelSalesOrder;
use App\Actions\Sales\ConfirmSalesOrder;
use App\Actions\Sales\FulfilSalesOrder;
use App\Actions\Sales\RecordSalesPayment;
use App\Actions\Sales\UpdateDelivery;
use App\Enums\DeliveryStatus;
use App\Enums\PaymentKind;
use App\Enums\PaymentMethod;
use App\Enums\SerialStatus;
use App\Enums\TrackingMode;
use App\Filament\App\Resources\SalesOrders\SalesOrderResource;
use App\Filament\App\Resources\SalesOrders\Schemas\OnlineOrder;
use App\Filament\App\Support\DomainActionRunner;
use App\Filament\App\Support\Inventory\StockItem;
use App\Filament\App\Support\Tenant;
use App\Http\Controllers\InvoicePdfController;
use App\Http\Controllers\PosReceiptController;
use App\Models\Invoice;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\SerialNumber;
use App\Services\Shop\ShopPayments;
use App\Support\Inventory\Quantity;
use Brick\Money\Money;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;

class ViewSalesOrder extends ViewRecord
{
    protected static string $resource = SalesOrderResource::class;

    protected function resolveRecord(int|string $key): Model
    {
        return parent::resolveRecord($key)->load([
            'customer', 'warehouse', 'invoice', 'items.variant.product', 'items.batch', 'payments', 'returns', 'delivery', 'shopPayments',
        ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('confirm')
                ->label(__('sales.actions.confirm'))
                ->icon(Heroicon::OutlinedCheckCircle)
                ->requiresConfirmation()
                ->modalDescription(__('sales.confirm.confirm'))
                ->authorize('confirm')
                ->action(fn (SalesOrder $record, ConfirmSalesOrder $confirm) => $this->runAndReload(
                    fn () => $confirm($record, Tenant::user()), __('sales.notifications.confirmed'),
                )),
            Action::make('fulfil')
                ->label(__('sales.actions.fulfil'))
                ->icon(Heroicon::OutlinedTruck)
                ->color('success')
                ->authorize('fulfil')
                ->modalDescription(fn (SalesOrder $record): string => __('sales.help.fulfil', ['warehouse' => $record->warehouse->name]))
                ->modalSubmitActionLabel(__('sales.actions.fulfil'))
                ->schema(fn (SalesOrder $record): array => [
                    ...$this->serialFields($record),
                    ...($record->delivery === null ? [] : OnlineOrder::trackingFields($record->delivery)),
                ])
                ->action(fn (SalesOrder $record, array $data, FulfilSalesOrder $fulfil) => $this->runAndReload(
                    fn (): Invoice => $fulfil($record, Tenant::user(), $data['serials'] ?? [], OnlineOrder::tracking($data)),
                    fn (Invoice $invoice): string => __('sales.notifications.fulfilled', ['number' => $invoice->number]),
                )),
            Action::make('updateDelivery')
                ->label(__('shop.order.update_delivery'))
                ->icon(Heroicon::OutlinedMapPin)
                ->color('gray')
                ->authorize('updateDelivery')
                ->schema(fn (SalesOrder $record): array => $record->delivery === null ? [] : [
                    OnlineOrder::statusField($record->delivery),
                    ...OnlineOrder::trackingFields($record->delivery),
                ])
                ->action(fn (SalesOrder $record, array $data, UpdateDelivery $update) => $this->runAndReload(
                    fn () => $update($record, DeliveryStatus::from($data['status']), OnlineOrder::tracking($data)), __('shop.order.delivery_updated'),
                )),
            Action::make('markRefunded')
                ->label(__('shop.order.mark_refunded'))
                ->icon(Heroicon::OutlinedReceiptRefund)
                ->color('warning')
                ->requiresConfirmation()
                ->modalDescription(__('shop.order.mark_refunded_help'))
                ->visible(fn (SalesOrder $record): bool => OnlineOrder::refundsDue($record)->isNotEmpty() && Tenant::allows('sales.payments'))
                ->action(fn (SalesOrder $record, ShopPayments $payments) => $this->runAndReload(
                    fn () => OnlineOrder::refundsDue($record)->each($payments->markRefunded(...)), __('shop.order.marked_refunded'),
                )),
            Action::make('recordPayment')
                ->label(__('sales.actions.record_payment'))
                ->icon(Heroicon::OutlinedBanknotes)
                ->color('success')
                ->authorize('recordPayment')
                ->schema(fn (SalesOrder $record): array => $this->paymentFields($record->balance()))
                ->action(fn (SalesOrder $record, array $data, RecordSalesPayment $recordPayment) => $this->runAndReload(
                    fn () => $recordPayment($record, Tenant::user(), PaymentKind::Payment, $data), __('sales.notifications.payment_recorded'),
                )),
            Action::make('return')
                ->label(__('sales.actions.return'))
                ->icon(Heroicon::OutlinedArrowUturnLeft)
                ->color('gray')
                ->authorize('returnGoods')
                ->url(fn (SalesOrder $record): string => $this->getResourceUrl('return', ['record' => $record])),
            Action::make('invoice')
                ->label(__('sales.actions.invoice_pdf'))
                ->icon(Heroicon::OutlinedDocumentArrowDown)
                ->color('gray')
                ->visible(fn (SalesOrder $record): bool => $record->invoice !== null)
                ->url(fn (SalesOrder $record): ?string => $record->invoice === null ? null : InvoicePdfController::url($record->invoice))
                ->openUrlInNewTab(),
            Action::make('receipt')
                ->label(__('pos.receipt'))
                ->icon(Heroicon::OutlinedPrinter)
                ->color('gray')
                ->authorize('printReceipt')
                ->url(fn (SalesOrder $record): string => PosReceiptController::url($record))
                ->openUrlInNewTab(),
            ActionGroup::make([
                Action::make('refund')
                    ->label(__('sales.actions.refund'))
                    ->icon(Heroicon::OutlinedReceiptRefund)
                    ->authorize('refund')
                    ->schema(fn (SalesOrder $record): array => $this->paymentFields($record->refundable()))
                    ->action(fn (SalesOrder $record, array $data, RecordSalesPayment $recordPayment) => $this->runAndReload(
                        fn () => $recordPayment($record, Tenant::user(), PaymentKind::Refund, $data), __('sales.notifications.refunded'),
                    )),
                Action::make('cancel')
                    ->label(__('sales.actions.cancel'))
                    ->icon(Heroicon::OutlinedXCircle)
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalDescription(__('sales.confirm.cancel'))
                    ->authorize('cancel')
                    ->action(fn (SalesOrder $record, CancelSalesOrder $cancel) => $this->runAndReload(
                        fn () => $cancel($record, Tenant::user()), __('sales.notifications.cancelled'),
                    )),
                EditAction::make(),
                DeleteAction::make(),
            ]),
        ];
    }

    /**
     * One serial-number field per serial-tracked line, suggesting the units in stock where it ships from.
     *
     * @return list<TagsInput>
     */
    private function serialFields(SalesOrder $order): array
    {
        return $order->items
            ->filter(fn (SalesOrderItem $item): bool => $item->variant->product->tracking_mode === TrackingMode::Serial)
            ->map(fn (SalesOrderItem $item): TagsInput => TagsInput::make("serials.{$item->id}")
                ->label(StockItem::label($item->variant).' × '.Quantity::format($item->quantity))
                ->helperText(__('sales.help.fulfil_serials'))
                ->suggestions(fn (): array => SerialNumber::query()
                    ->where('product_variant_id', $item->product_variant_id)
                    ->where('warehouse_id', $order->warehouse_id)
                    ->where('status', SerialStatus::InStock)
                    ->orderBy('serial')
                    ->limit(200)
                    ->pluck('serial')
                    ->all())
                ->splitKeys(['Tab', ','])
                ->reorderable(false)
                ->required())
            ->values()
            ->all();
    }

    /**
     * @return list<TextInput|Select|DatePicker|Textarea>
     */
    private function paymentFields(Money $suggested): array
    {
        $currency = $suggested->getCurrency()->getCurrencyCode();

        return [
            TextInput::make('amount')
                ->label(__('sales.fields.amount'))
                ->default((string) $suggested->getAmount())
                ->prefix($currency)
                ->required()
                ->inputMode('decimal')
                ->rule('numeric')
                ->rule('gt:0')
                ->rule('decimal:0,'.$suggested->getCurrency()->getDefaultFractionDigits()),
            Select::make('method')
                ->label(__('sales.fields.method'))
                ->options(PaymentMethod::class)
                ->default(PaymentMethod::Cash->value)
                ->required()
                ->native(false),
            DatePicker::make('paid_on')
                ->label(__('sales.fields.paid_on'))
                ->default(fn (): string => Tenant::today())
                ->maxDate(fn (): string => Tenant::today())
                ->required()
                ->native(false),
            TextInput::make('reference')
                ->label(__('sales.fields.reference'))
                ->helperText(__('sales.help.payment_reference'))
                ->maxLength(100),
            Textarea::make('note')
                ->label(__('sales.fields.note'))
                ->rows(2)
                ->maxLength(2000),
        ];
    }

    /**
     * @param  string|Closure(mixed): string  $success
     */
    private function runAndReload(Closure $action, string|Closure $success): void
    {
        DomainActionRunner::run($action, $success);
        $this->redirect($this->getResourceUrl('view', ['record' => $this->getRecord()]));
    }
}

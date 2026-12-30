<?php

namespace App\Filament\App\Resources\SalesOrders\Schemas;

use App\Enums\DeliveryStatus;
use App\Enums\SalesOrderStatus;
use App\Enums\ShopPaymentStatus;
use App\Filament\App\Support\LineItemTable;
use App\Filament\App\Support\Tenant;
use App\Models\SalesOrder;
use App\Models\SalesOrderDelivery;
use App\Models\ShopPayment;
use App\Models\Storefront;
use App\Support\Money\MoneyFormatter;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;

/**
 * What the sales order page adds for an order of the online shop: who and
 * where it goes to, its parcel and its online payments.
 */
final class OnlineOrder
{
    public static function section(): Section
    {
        return Section::make(__('shop.order.section'))
            ->icon(Heroicon::OutlinedGlobeAlt)
            ->columns(['default' => 1, 'sm' => 2, 'lg' => 4])
            ->visible(fn (SalesOrder $record): bool => $record->delivery !== null)
            ->schema([
                TextEntry::make('refund_due')
                    ->hiddenLabel()
                    ->state(fn (SalesOrder $record): array => self::refundsDue($record)->map(fn (ShopPayment $payment): string => __('shop.order.refund_due', [
                        'amount' => MoneyFormatter::format($payment->amount),
                        'transaction' => $payment->bank_transaction_id ?? $payment->transaction_id,
                    ]))->values()->all())
                    ->listWithLineBreaks()
                    ->icon(Heroicon::OutlinedExclamationTriangle)
                    ->color('danger')
                    ->visible(fn (SalesOrder $record): bool => self::refundsDue($record)->isNotEmpty())
                    ->columnSpanFull(),
                TextEntry::make('risky')
                    ->hiddenLabel()
                    ->state(__('shop.order.risky'))
                    ->icon(Heroicon::OutlinedExclamationTriangle)
                    ->color('warning')
                    ->visible(fn (SalesOrder $record): bool => $record->shopPayments->contains(fn (ShopPayment $payment): bool => $payment->is_risky && $payment->status === ShopPaymentStatus::Paid))
                    ->columnSpanFull(),
                TextEntry::make('test_payment')
                    ->hiddenLabel()
                    ->state(__('shop.order.test_payment'))
                    ->icon(Heroicon::OutlinedExclamationTriangle)
                    ->color('danger')
                    ->visible(fn (SalesOrder $record): bool => $record->shopPayments->contains(fn (ShopPayment $payment): bool => $payment->is_sandbox && $payment->status === ShopPaymentStatus::Paid))
                    ->columnSpanFull(),
                TextEntry::make('delivery.name')
                    ->label(__('shop.order.customer'))
                    ->belowContent(fn (SalesOrder $record): ?string => $record->delivery?->email),
                TextEntry::make('delivery.phone')
                    ->label(__('sales.fields.phone'))
                    ->url(fn (?string $state): ?string => $state === null ? null : 'tel:'.$state)
                    ->color('primary')
                    ->icon(Heroicon::OutlinedPhone),
                TextEntry::make('delivery_address')
                    ->label(__('shop.order.address'))
                    ->state(fn (SalesOrder $record): ?string => $record->delivery?->fullAddress())
                    ->belowContent(fn (SalesOrder $record): ?string => $record->delivery?->zone)
                    ->copyable(),
                TextEntry::make('delivery.payment_method')
                    ->label(__('shop.order.payment'))
                    ->belowContent(fn (SalesOrder $record): ?string => $record->delivery?->payment_expires_at === null ? null : __('shop.order.pay_until', [
                        'time' => $record->delivery->payment_expires_at->timezone(Tenant::company()->timezone)->format('H:i'),
                    ])),
                TextEntry::make('delivery_status')
                    ->label(__('shop.order.delivery'))
                    ->state(fn (SalesOrder $record): ?string => self::deliveryLabel($record))
                    ->badge()
                    ->color(fn (SalesOrder $record): string => self::deliveryColor($record))
                    ->belowContent(fn (SalesOrder $record): ?string => self::packBy($record))
                    ->placeholder(__('sales.none')),
                TextEntry::make('delivery.courier')->label(__('shop.order.courier'))->placeholder(__('sales.none')),
                TextEntry::make('delivery.tracking_code')
                    ->label(__('shop.order.tracking_code'))
                    ->placeholder(__('sales.none'))
                    ->url(fn (SalesOrder $record): ?string => $record->delivery?->tracking_url, shouldOpenInNewTab: true)
                    ->color(fn (SalesOrder $record): ?string => $record->delivery?->tracking_url === null ? null : 'primary'),
                TextEntry::make('delivery.source')
                    ->label(__('shop.order.source'))
                    ->formatStateUsing(fn (string $state): string => __('shop.order.sources.'.$state)),
                TextEntry::make('delivery.coupon')
                    ->label(__('shop.order.coupon'))
                    ->visible(fn (SalesOrder $record): bool => $record->delivery?->coupon !== null),
                RepeatableEntry::make('shopPayments')
                    ->label(__('shop.order.online_payments'))
                    ->visible(fn (SalesOrder $record): bool => $record->shopPayments->isNotEmpty())
                    ->columnSpanFull()
                    ->table(LineItemTable::columns())
                    ->schema([
                        TextEntry::make('transaction_id')
                            ->label(__('shop.order.transaction'))
                            ->state(fn (ShopPayment $record): string => $record->bank_transaction_id ?? $record->transaction_id)
                            ->belowContent(fn (ShopPayment $record): ?string => $record->paid_with),
                        TextEntry::make('created_at')->label(__('sales.fields.paid_on'))->dateTime(),
                        TextEntry::make('status')->label(__('sales.fields.status'))->badge(),
                        TextEntry::make('amount')
                            ->label(__('sales.fields.amount'))
                            ->state(fn (ShopPayment $record): string => MoneyFormatter::format($record->amount))
                            ->alignEnd(),
                    ]),
            ]);
    }

    /**
     * Where the parcel is. Nothing to pack while the payment is awaited, or once cancelled.
     */
    public static function deliveryLabel(SalesOrder $order): ?string
    {
        return match (true) {
            $order->delivery === null, $order->status === SalesOrderStatus::Cancelled => null,
            $order->delivery->awaitsPayment() => __('shop.order.awaits_payment'),
            default => $order->delivery->status->getLabel(),
        };
    }

    /**
     * When the order is cancelled if nobody packs it.
     */
    private static function packBy(SalesOrder $order): ?string
    {
        $until = $order->delivery?->unpackedUntil(Storefront::current()?->cod_cancel_days);

        return $until === null ? null : __('shop.order.pack_by', [
            'time' => $until->timezone(Tenant::company()->timezone)->translatedFormat('j M Y, H:i'),
        ]);
    }

    public static function deliveryColor(SalesOrder $order): string
    {
        return $order->delivery === null || $order->delivery->awaitsPayment() ? 'gray' : $order->delivery->status->getColor();
    }

    public static function statusField(SalesOrderDelivery $delivery): Radio
    {
        $choices = $delivery->choices();

        return Radio::make('status')
            ->label(__('shop.order.delivery'))
            ->options(collect($choices)->mapWithKeys(fn (DeliveryStatus $status): array => [$status->value => $status->getLabel()])->all())
            // The next step is what they came for.
            ->default(collect($choices)->last()?->value)
            ->required();
    }

    /**
     * @return list<TextInput>
     */
    public static function trackingFields(SalesOrderDelivery $delivery): array
    {
        return [
            TextInput::make('courier')
                ->label(__('shop.order.courier'))
                ->helperText(__('shop.order.tracking_help'))
                ->default($delivery->courier)
                ->maxLength(100),
            TextInput::make('tracking_code')
                ->label(__('shop.order.tracking_code'))
                ->default($delivery->tracking_code)
                ->maxLength(100),
            TextInput::make('tracking_url')
                ->label(__('shop.order.tracking_url'))
                ->default($delivery->tracking_url)
                ->placeholder('https://')
                ->rule('url:http,https')
                ->maxLength(500),
        ];
    }

    /**
     * The tracking part of a form's data; nothing for orders without a delivery.
     *
     * @param  array<string, mixed>  $data
     * @return array{courier?: string|null, tracking_code?: string|null, tracking_url?: string|null}
     */
    public static function tracking(array $data): array
    {
        return Arr::only($data, ['courier', 'tracking_code', 'tracking_url']);
    }

    /**
     * Payments that have to go back to the customer.
     *
     * @return Collection<int, ShopPayment>
     */
    public static function refundsDue(SalesOrder $order): Collection
    {
        return $order->shopPayments->where('status', ShopPaymentStatus::RefundDue)->toBase();
    }
}

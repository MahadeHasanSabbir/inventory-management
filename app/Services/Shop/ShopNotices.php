<?php

namespace App\Services\Shop;

use App\Models\SalesOrder;
use App\Models\ShopPayment;
use App\Notifications\ShopOrderNotification;
use App\Support\Inventory\AlertRecipients;
use App\Support\Money\MoneyFormatter;
use App\Support\Tenancy\CurrentCompany;
use Brick\Money\Money;
use Illuminate\Support\Facades\Notification;

/**
 * Tells the company's staff about online orders, once the transaction commits.
 */
final class ShopNotices
{
    public function __construct(private readonly CurrentCompany $current) {}

    /**
     * An order to pack: placed for cash on delivery, or paid online.
     */
    public function newOrder(SalesOrder $order): void
    {
        $this->send(ShopOrderNotification::NEW_ORDER, 'sales.fulfil', $order, $order->total);
    }

    /**
     * A cash order was cancelled because nobody packed it in time.
     */
    public function unpacked(SalesOrder $order): void
    {
        $this->send(ShopOrderNotification::UNPACKED, 'sales.fulfil', $order, $order->total);
    }

    /**
     * Money arrived that the order could not take.
     */
    public function refundDue(ShopPayment $payment): void
    {
        $this->send(ShopOrderNotification::REFUND_DUE, 'sales.payments', $payment->salesOrder, $payment->amount);
    }

    /**
     * The gateway advises checking a payment before sending the goods.
     */
    public function riskyPayment(ShopPayment $payment): void
    {
        $this->send(ShopOrderNotification::RISKY, 'sales.payments', $payment->salesOrder, $payment->amount);
    }

    /**
     * A payment made in SSLCommerz's test mode: there is no money.
     */
    public function testPayment(ShopPayment $payment): void
    {
        $this->send(ShopOrderNotification::TEST, 'sales.payments', $payment->salesOrder, $payment->amount);
    }

    private function send(string $message, string $permission, SalesOrder $order, Money $amount): void
    {
        $company = $this->current->require();

        Notification::send(AlertRecipients::for($company, $permission), new ShopOrderNotification($message, $company, $order->id, [
            'number' => $order->number,
            'amount' => MoneyFormatter::format($amount),
        ]));
    }
}

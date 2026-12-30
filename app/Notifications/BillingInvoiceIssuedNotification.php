<?php

namespace App\Notifications;

use App\Billing\BillingService;
use App\Billing\Models\BillingInvoice;
use App\Support\Money\MoneyFormatter;
use Filament\Actions\Action;
use Filament\Notifications\Notification as FilamentNotification;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * A renewal invoice is ready to pay (SSLCommerz), by email and in the panel.
 */
class BillingInvoiceIssuedNotification extends Notification
{
    public function __construct(public readonly BillingInvoice $invoice) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('billing.notifications.invoice_issued_subject', ['company' => $this->invoice->company->name]))
            ->line(__('billing.notifications.invoice_issued_body', $this->replacements()))
            ->action(__('billing.actions.pay'), BillingService::returnUrl($this->invoice->company));
    }

    /**
     * @return array<string, mixed>
     */
    public function toDatabase(object $notifiable): array
    {
        return FilamentNotification::make()
            ->info()
            ->title(__('billing.notifications.invoice_issued_subject', ['company' => $this->invoice->company->name]))
            ->body(__('billing.notifications.invoice_issued_body', $this->replacements()))
            ->actions([
                Action::make('pay')->label(__('billing.actions.pay'))->url(BillingService::returnUrl($this->invoice->company)),
            ])
            ->getDatabaseMessage();
    }

    /**
     * @return array<string, string>
     */
    private function replacements(): array
    {
        return [
            'number' => $this->invoice->number,
            'plan' => $this->invoice->planLabel(),
            'amount' => MoneyFormatter::format($this->invoice->amount),
            'due' => (string) $this->invoice->due_on?->toDateString(),
        ];
    }
}

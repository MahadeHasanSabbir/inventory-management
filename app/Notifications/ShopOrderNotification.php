<?php

namespace App\Notifications;

use App\Models\Company;
use Filament\Actions\Action;
use Filament\Notifications\Notification as FilamentNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Something about an online order that staff should act on, by email and in
 * the panel: shop.notifications.<message>. Holds plain values, so it needs no
 * company context in the queue, and nothing the customer typed, which an
 * email could show as a link.
 */
class ShopOrderNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public const string NEW_ORDER = 'new_order';

    public const string UNPACKED = 'unpacked';

    public const string REFUND_DUE = 'refund_due';

    public const string RISKY = 'risky';

    public const string TEST = 'test';

    /**
     * @param  array<string, string>  $values
     */
    public function __construct(
        public readonly string $message,
        public readonly Company $company,
        public readonly int $orderId,
        public readonly array $values,
    ) {
        $this->afterCommit();
    }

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
            ->subject($this->text('title'))
            ->line($this->text('body'))
            ->action(__('shop.notifications.open'), $this->url());
    }

    /**
     * @return array<string, mixed>
     */
    public function toDatabase(object $notifiable): array
    {
        return FilamentNotification::make()
            ->status($this->message === self::NEW_ORDER ? 'success' : 'warning')
            ->title($this->text('title'))
            ->body($this->text('body'))
            ->actions([Action::make('open')->label(__('shop.notifications.open'))->url($this->url())])
            ->getDatabaseMessage();
    }

    private function text(string $part): string
    {
        return __("shop.notifications.{$this->message}.{$part}", [...$this->values, 'company' => $this->company->name]);
    }

    private function url(): string
    {
        return route('filament.app.resources.sales-orders.view', ['tenant' => $this->company, 'record' => $this->orderId]);
    }
}

<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Daily email: items at or below their reorder point, and batches expiring
 * soon. Rows arrive as plain values, so the mail needs no tenant context.
 */
class InventoryDigestNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public const int MAX_ROWS = 50;

    /**
     * @param  list<array{name: array<string, string>, options: string|null, sku: string, available: string, reorder: string}>  $lowStock
     * @param  list<array{name: array<string, string>, options: string|null, sku: string, lot: string, expires_on: string, warehouse: string, on_hand: string}>  $expiring
     */
    public function __construct(
        public readonly string $companyName,
        public readonly array $lowStock,
        public readonly array $expiring,
        public readonly int $expiryDays,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject(__('inventory.digest.subject', ['company' => $this->companyName]))
            ->greeting(__('inventory.digest.greeting'))
            ->line(__('inventory.digest.intro', ['company' => $this->companyName]));

        if ($this->lowStock !== []) {
            $mail->line('**'.__('inventory.digest.low_stock', ['count' => count($this->lowStock)]).'**');

            foreach (array_slice($this->lowStock, 0, self::MAX_ROWS) as $row) {
                $mail->line(__('inventory.digest.low_stock_row', [
                    'item' => $this->name($row),
                    'sku' => $row['sku'],
                    'available' => (float) $row['available'],
                    'reorder' => (float) $row['reorder'],
                ]));
            }
        }

        if ($this->expiring !== []) {
            $mail->line('**'.__('inventory.digest.expiring', ['count' => count($this->expiring), 'days' => $this->expiryDays]).'**');

            foreach (array_slice($this->expiring, 0, self::MAX_ROWS) as $row) {
                $mail->line(__('inventory.digest.expiring_row', [
                    'item' => $this->name($row),
                    'lot' => $row['lot'],
                    'date' => $row['expires_on'],
                    'warehouse' => $row['warehouse'],
                    'quantity' => (float) $row['on_hand'],
                ]));
            }
        }

        return $mail;
    }

    /**
     * @param  array{name: array<string, string>, options: string|null}  $row
     */
    private function name(array $row): string
    {
        $name = $row['name'][app()->getLocale()] ?? $row['name'][config('app.fallback_locale')] ?? (string) reset($row['name']);

        return $row['options'] === null ? $name : "{$name} · {$row['options']}";
    }
}

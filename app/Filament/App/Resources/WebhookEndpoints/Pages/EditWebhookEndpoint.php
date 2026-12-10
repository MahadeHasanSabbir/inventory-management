<?php

namespace App\Filament\App\Resources\WebhookEndpoints\Pages;

use App\Filament\App\Resources\WebhookEndpoints\WebhookEndpointResource;
use App\Models\WebhookEndpoint;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;

class EditWebhookEndpoint extends EditRecord
{
    protected static string $resource = WebhookEndpointResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('rotateSecret')
                ->label(__('api.webhooks.rotate_secret'))
                ->icon(Heroicon::OutlinedArrowPath)
                ->color('warning')
                ->requiresConfirmation()
                ->modalDescription(__('api.webhooks.rotate_confirm'))
                ->action(function (WebhookEndpoint $record): void {
                    $record->rotateSecret();
                    $this->refreshFormData(['secret']);

                    Notification::make()->success()->title(__('api.webhooks.secret_rotated'))->send();
                }),
            DeleteAction::make(),
        ];
    }
}

<?php

namespace App\Filament\App\Resources\WebhookEndpoints\RelationManagers;

use App\Enums\WebhookDeliveryStatus;
use App\Jobs\DeliverWebhook;
use App\Models\WebhookDelivery;
use Filament\Actions\Action;
use Filament\Infolists\Components\CodeEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Component;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * What was sent to the endpoint and how it answered, with a resend.
 */
class DeliveriesRelationManager extends RelationManager
{
    protected static string $relationship = 'deliveries';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('api.webhooks.deliveries');
    }

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            // The list leaves out payloads and response bodies; "details" reads them.
            ->modifyQueryUsing(fn (Builder $query) => $query->select(['id', 'company_id', 'webhook_endpoint_id', 'uuid', 'event', 'status', 'attempts', 'response_status', 'error', 'created_at']))
            ->defaultSort('created_at', 'desc')
            ->poll('30s')
            ->columns([
                TextColumn::make('event')
                    ->label(__('api.webhooks.fields.event'))
                    ->description(fn (WebhookDelivery $record): string => $record->created_at?->diffForHumans() ?? '')
                    ->badge()
                    ->color('gray'),
                TextColumn::make('status')
                    ->label(__('api.webhooks.fields.status'))
                    ->badge(),
                TextColumn::make('response_status')
                    ->label(__('api.webhooks.fields.response'))
                    ->placeholder('—')
                    ->visibleFrom('sm'),
                TextColumn::make('attempts')
                    ->label(__('api.webhooks.fields.attempts'))
                    ->alignEnd()
                    ->visibleFrom('md'),
                TextColumn::make('error')
                    ->label(__('api.webhooks.fields.error'))
                    ->limit(50)
                    ->placeholder('—')
                    ->visibleFrom('lg'),
            ])
            ->filters([
                SelectFilter::make('status')->label(__('api.webhooks.fields.status'))->options(WebhookDeliveryStatus::class),
            ])
            ->recordActions([
                Action::make('details')
                    ->label(__('api.webhooks.details'))
                    ->icon(Heroicon::OutlinedEye)
                    ->color('gray')
                    ->modalWidth('3xl')
                    ->modalSubmitAction(false)
                    ->schema(fn (WebhookDelivery $record): array => self::details(WebhookDelivery::query()->findOrFail($record->id))),
                Action::make('resend')
                    ->label(__('api.webhooks.resend'))
                    ->icon(Heroicon::OutlinedArrowPath)
                    ->visible(fn (WebhookDelivery $record): bool => $record->status !== WebhookDeliveryStatus::Pending)
                    ->requiresConfirmation()
                    ->action(function (WebhookDelivery $record): void {
                        $record->forceFill(['status' => WebhookDeliveryStatus::Pending, 'attempts' => 0, 'error' => null])->save();
                        DeliverWebhook::dispatch($record->company_id, $record->id);

                        Notification::make()->success()->title(__('api.webhooks.resent'))->send();
                    }),
            ]);
    }

    /**
     * @return list<Component>
     */
    private static function details(WebhookDelivery $delivery): array
    {
        return [
            TextEntry::make('uuid')->label(__('api.webhooks.fields.delivery_id'))->state($delivery->uuid)->copyable(),
            CodeEntry::make('payload')->label(__('api.webhooks.fields.payload'))->state($delivery->payload),
            TextEntry::make('response_body')
                ->label(__('api.webhooks.fields.response_body'))
                ->state($delivery->response_body ?? $delivery->error)
                ->placeholder('—')
                ->fontFamily('mono'),
        ];
    }
}

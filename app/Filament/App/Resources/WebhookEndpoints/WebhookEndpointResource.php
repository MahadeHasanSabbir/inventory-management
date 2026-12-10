<?php

namespace App\Filament\App\Resources\WebhookEndpoints;

use App\Enums\WebhookEvent;
use App\Filament\App\Resources\WebhookEndpoints\Pages\CreateWebhookEndpoint;
use App\Filament\App\Resources\WebhookEndpoints\Pages\EditWebhookEndpoint;
use App\Filament\App\Resources\WebhookEndpoints\Pages\ListWebhookEndpoints;
use App\Filament\App\Resources\WebhookEndpoints\RelationManagers\DeliveriesRelationManager;
use App\Models\WebhookEndpoint;
use App\Webhooks\WebhookUrlGuard;
use BackedEnum;
use Closure;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class WebhookEndpointResource extends Resource
{
    protected static ?string $model = WebhookEndpoint::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBolt;

    protected static ?int $navigationSort = 97;

    protected static ?string $slug = 'webhooks';

    protected static ?string $recordTitleAttribute = 'url';

    public static function getNavigationGroup(): ?string
    {
        return __('navigation.settings');
    }

    public static function getNavigationLabel(): string
    {
        return __('api.webhooks.title');
    }

    public static function getModelLabel(): string
    {
        return __('api.webhooks.endpoint');
    }

    public static function getPluralModelLabel(): string
    {
        return __('api.webhooks.endpoints');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                TextInput::make('url')
                    ->label(__('api.webhooks.fields.url'))
                    ->helperText(__('api.webhooks.help.url'))
                    ->url()
                    ->required()
                    ->maxLength(2048)
                    ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                        if (is_string($value) && ($problem = WebhookUrlGuard::problem($value)) !== null) {
                            $fail($problem);
                        }
                    }),
                TextInput::make('description')
                    ->label(__('api.webhooks.fields.description'))
                    ->maxLength(160),
                CheckboxList::make('events')
                    ->label(__('api.webhooks.fields.events'))
                    ->options(WebhookEvent::class)
                    ->required()
                    ->bulkToggleable(),
                Toggle::make('is_active')
                    ->label(__('api.webhooks.fields.active'))
                    ->helperText(__('api.webhooks.help.active'))
                    ->default(true),
                TextInput::make('secret')
                    ->label(__('api.webhooks.fields.secret'))
                    ->helperText(__('api.webhooks.help.secret'))
                    ->formatStateUsing(fn (?WebhookEndpoint $record): ?string => $record?->secret)
                    ->password()
                    ->revealable()
                    ->copyable()
                    ->readOnly()
                    ->dehydrated(false)
                    ->visibleOn('edit'),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->emptyStateDescription(__('api.webhooks.empty_help'))
            ->columns([
                TextColumn::make('url')
                    ->label(__('api.webhooks.fields.url'))
                    ->description(fn (WebhookEndpoint $record): ?string => $record->description)
                    ->limit(60)
                    ->searchable(['url', 'description'])
                    ->weight('bold'),
                TextColumn::make('events')
                    ->label(__('api.webhooks.fields.events'))
                    ->badge()
                    ->visibleFrom('lg'),
                TextColumn::make('last_succeeded_at')
                    ->label(__('api.webhooks.fields.last_succeeded'))
                    ->since()
                    ->placeholder('—')
                    ->visibleFrom('md'),
                TextColumn::make('last_failed_at')
                    ->label(__('api.webhooks.fields.last_failed'))
                    ->since()
                    ->placeholder('—')
                    ->color('danger')
                    ->visibleFrom('md'),
                IconColumn::make('is_active')->label(__('api.webhooks.fields.active'))->boolean(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            DeliveriesRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListWebhookEndpoints::route('/'),
            'create' => CreateWebhookEndpoint::route('/create'),
            'edit' => EditWebhookEndpoint::route('/{record}/edit'),
        ];
    }
}

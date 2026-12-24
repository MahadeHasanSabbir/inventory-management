<?php

namespace App\Filament\Admin\Resources\LoginEvents;

use App\Enums\LoginEventType;
use App\Filament\Admin\Resources\LoginEvents\Pages\ListLoginEvents;
use App\Filament\Admin\Support\BlockIpForm;
use App\Filament\Support\DateRangeFilter;
use App\Models\LoginEvent;
use App\Support\Security\UserAgent;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Sign-ins, failures, sign-outs and lockouts across the platform. Read-only.
 */
class LoginEventResource extends Resource
{
    protected static ?string $model = LoginEvent::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldCheck;

    protected static ?int $navigationSort = 40;

    public static function getNavigationGroup(): ?string
    {
        return __('navigation.system');
    }

    public static function getModelLabel(): string
    {
        return __('security.login_events.title_singular');
    }

    public static function getPluralModelLabel(): string
    {
        return __('security.login_events.title');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('user:id,name'))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('created_at')
                    ->label(__('security.login_events.fields.when'))
                    ->dateTime()
                    ->sortable(query: fn (Builder $query, string $direction) => $query->orderBy('id', $direction))->visibleFrom('md'),
                TextColumn::make('event')
                    ->label(__('security.login_events.fields.event'))
                    ->badge(),
                TextColumn::make('email')
                    ->label(__('security.login_events.fields.email'))
                    ->description(fn (LoginEvent $record): ?string => $record->user?->name)
                    ->searchable(),
                TextColumn::make('ip_address')
                    ->label(__('security.login_events.fields.ip'))
                    ->searchable()
                    ->visibleFrom('md'),
                TextColumn::make('user_agent')
                    ->label(__('security.login_events.fields.device'))
                    ->formatStateUsing(fn (?string $state): string => UserAgent::describe($state))
                    ->tooltip(fn (?string $state): ?string => $state)
                    ->visibleFrom('lg'),
            ])
            ->filters([
                SelectFilter::make('event')
                    ->label(__('security.login_events.fields.event'))
                    ->options(LoginEventType::class)
                    ->multiple(),
                DateRangeFilter::make(__('security.login_events.fields.when')),
            ])
            ->recordActions([
                Action::make('blockIp')
                    ->label(__('security.blocked_ips.block'))
                    ->icon(Heroicon::OutlinedNoSymbol)
                    ->color('danger')
                    ->visible(fn (LoginEvent $record): bool => $record->ip_address !== null && $record->ip_address !== request()->ip())
                    ->modalWidth(Width::Medium)
                    ->modalSubmitActionLabel(__('security.blocked_ips.block'))
                    ->fillForm(fn (LoginEvent $record): array => ['address' => $record->ip_address, 'hours' => 24])
                    ->schema(BlockIpForm::components())
                    ->action(function (array $data): void {
                        BlockIpForm::save($data);

                        Notification::make()->success()->title(__('security.blocked_ips.blocked'))->send();
                    }),
            ])
            ->emptyStateIcon(Heroicon::OutlinedShieldCheck);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListLoginEvents::route('/'),
        ];
    }
}

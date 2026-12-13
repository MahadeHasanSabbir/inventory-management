<?php

namespace App\Filament\App\Pages;

use App\Enums\ApiAbility;
use App\Filament\App\Support\Tenant;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * The company's API tokens, for its shop or other systems: create one with
 * chosen abilities and an expiry (its secret is shown once), and revoke them.
 */
class ApiTokens extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedKey;

    protected static ?int $navigationSort = 96;

    protected static ?string $slug = 'api-tokens';

    /**
     * Expiry choices in days; 0 means never.
     */
    private const array EXPIRY_DAYS = [30, 90, 180, 365, 0];

    public static function canAccess(): bool
    {
        return Tenant::allows('api.manage');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('navigation.settings');
    }

    public static function getNavigationLabel(): string
    {
        return __('api.tokens.title');
    }

    public function getTitle(): string
    {
        return __('api.tokens.title');
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('api.tokens.about_title'))
                ->description(__('api.tokens.about'))
                ->collapsible()
                ->collapsed()
                ->schema([
                    TextEntry::make('base_url')
                        ->label(__('api.tokens.base_url'))
                        ->state(url('/api/v1'))
                        ->copyable(),
                    TextEntry::make('docs_url')
                        ->label(__('api.tokens.docs'))
                        ->state(url('/docs/api'))
                        ->url(url('/docs/api'), shouldOpenInNewTab: true),
                ]),
            EmbeddedTable::make(),
        ]);
    }

    public function table(Table $table): Table
    {
        $company = Tenant::company();

        return $table
            ->query(fn (): Builder => PersonalAccessToken::query()
                ->where('tokenable_type', $company->getMorphClass())
                ->where('tokenable_id', $company->getKey()))
            ->defaultSort('created_at', 'desc')
            ->emptyStateHeading(__('api.tokens.empty'))
            ->emptyStateDescription(__('api.tokens.empty_help'))
            ->columns([
                TextColumn::make('name')
                    ->label(__('api.tokens.fields.name'))
                    ->searchable()
                    ->weight('bold')
                    ->description(fn (PersonalAccessToken $record): string => __('api.tokens.created', ['date' => $record->created_at?->toFormattedDateString()])),
                TextColumn::make('abilities')
                    ->label(__('api.tokens.fields.abilities'))
                    ->badge()
                    ->visibleFrom('md'),
                TextColumn::make('last_used_at')
                    ->label(__('api.tokens.fields.last_used'))
                    ->since()
                    ->placeholder(__('api.tokens.never_used'))
                    ->visibleFrom('sm'),
                TextColumn::make('expires_at')
                    ->label(__('api.tokens.fields.expires'))
                    ->date()
                    ->placeholder(__('api.tokens.never_expires'))
                    ->color(fn (PersonalAccessToken $record): ?string => $record->expires_at?->isPast() ? 'danger' : null)->visibleFrom('md'),
            ])
            ->headerActions([
                $this->createAction(),
            ])
            ->recordActions([
                Action::make('revoke')
                    ->label(__('api.tokens.revoke'))
                    ->icon(Heroicon::OutlinedNoSymbol)
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalDescription(__('api.tokens.revoke_confirm'))
                    ->action(function (PersonalAccessToken $record): void {
                        $record->delete();

                        Notification::make()->success()->title(__('api.tokens.revoked'))->send();
                    }),
            ]);
    }

    private function createAction(): Action
    {
        return Action::make('create')
            ->label(__('api.tokens.create'))
            ->icon(Heroicon::OutlinedPlus)
            ->modalWidth('lg')
            ->schema([
                TextInput::make('name')
                    ->label(__('api.tokens.fields.name'))
                    ->helperText(__('api.tokens.name_help'))
                    ->required()
                    ->maxLength(100),
                CheckboxList::make('abilities')
                    ->label(__('api.tokens.fields.abilities'))
                    ->options(ApiAbility::class)
                    ->default([ApiAbility::CatalogRead->value, ApiAbility::StockRead->value])
                    ->required()
                    ->bulkToggleable(),
                Select::make('expires_in')
                    ->label(__('api.tokens.fields.expires'))
                    ->options(collect(self::EXPIRY_DAYS)->mapWithKeys(fn (int $days): array => [
                        $days => $days === 0 ? __('api.tokens.never_expires') : __('api.tokens.days', ['days' => $days]),
                    ])->all())
                    ->default(90)
                    ->required()
                    ->native(false),
            ])
            ->action(function (array $data, Action $action): void {
                $days = (int) $data['expires_in'];
                $abilities = ApiAbility::only($data['abilities']);

                $token = Tenant::company()->createToken(
                    trim($data['name']),
                    $abilities,
                    $days === 0 ? null : now()->addDays($days),
                );

                $this->replaceMountedAction('showToken', ['token' => $token->plainTextToken]);
            });
    }

    /**
     * The new token's secret, shown once right after it is created.
     */
    public function showTokenAction(): Action
    {
        return Action::make('showToken')
            ->modalHeading(__('api.tokens.created_title'))
            ->modalDescription(__('api.tokens.created_help'))
            ->modalIcon(Heroicon::OutlinedKey)
            ->modalWidth('xl')
            ->schema(fn (array $arguments): array => [
                TextEntry::make('token')
                    ->hiddenLabel()
                    ->state($arguments['token'] ?? '')
                    ->fontFamily('mono')
                    ->copyable()
                    ->copyMessage(__('api.tokens.copied')),
            ])
            ->modalSubmitAction(false)
            ->modalCancelActionLabel(__('api.tokens.done'));
    }
}

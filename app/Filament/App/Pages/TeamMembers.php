<?php

namespace App\Filament\App\Pages;

use App\Actions\Team\ChangeMemberRole;
use App\Actions\Team\RemoveMember;
use App\Enums\CompanyRole;
use App\Filament\App\Support\InviteMemberAction;
use App\Filament\App\Support\TeamActionRunner;
use App\Models\Company;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class TeamMembers extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static ?int $navigationSort = 90;

    protected static ?string $slug = 'team';

    public static function getNavigationGroup(): ?string
    {
        return __('navigation.settings');
    }

    public static function getNavigationLabel(): string
    {
        return __('team.members');
    }

    public function getTitle(): string
    {
        return __('team.members');
    }

    public static function canAccess(): bool
    {
        $user = Filament::auth()->user();
        $company = Filament::getTenant();

        return $user instanceof User
            && $company instanceof Company
            && $user->hasCompanyPermission($company, 'members.view');
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => User::query()->whereHas(
                'companies',
                fn (Builder $query) => $query->whereKey($this->company()->getKey()),
            ))
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')
                    ->label(__('team.fields.name'))
                    ->description(fn (User $record): string => $record->email)
                    ->searchable(['name', 'email'])
                    ->sortable(),
                TextColumn::make('role')
                    ->label(__('team.fields.role'))
                    ->badge()
                    ->state(fn (User $record): ?string => $record->roleIn($this->company())?->getLabel())->visibleFrom('md'),
                TextColumn::make('created_at')
                    ->label(__('team.fields.member_since'))
                    ->date()
                    ->visibleFrom('md'),
            ])
            ->headerActions([
                InviteMemberAction::make(),
            ])
            ->recordActions([
                Action::make('changeRole')
                    ->label(__('team.change_role'))
                    ->icon(Heroicon::OutlinedShieldCheck)
                    ->visible(fn (User $record): bool => $this->canManage($record))
                    ->modalWidth('md')
                    ->fillForm(fn (User $record): array => ['role' => $record->roleIn($this->company())?->value])
                    ->schema([
                        Select::make('role')
                            ->label(__('team.fields.role'))
                            ->options(CompanyRole::class)
                            ->required()
                            ->native(false),
                    ])
                    ->action(fn (User $record, array $data) => TeamActionRunner::run(
                        fn () => app(ChangeMemberRole::class)($this->company(), $this->user(), $record, CompanyRole::from($data['role'])),
                        __('team.notifications.role_changed'),
                    )),
                Action::make('remove')
                    ->label(__('team.remove'))
                    ->icon(Heroicon::OutlinedUserMinus)
                    ->color('danger')
                    ->visible(fn (User $record): bool => $this->canManage($record))
                    ->requiresConfirmation()
                    ->action(fn (User $record) => TeamActionRunner::run(
                        fn () => app(RemoveMember::class)($this->company(), $this->user(), $record),
                        __('team.notifications.removed'),
                    )),
            ]);
    }

    private function canManage(User $member): bool
    {
        return ! $member->is($this->user())
            && $this->user()->hasCompanyPermission($this->company(), 'members.manage');
    }

    private function company(): Company
    {
        /** @var Company */
        return Filament::getTenant();
    }

    private function user(): User
    {
        /** @var User */
        return Filament::auth()->user();
    }
}

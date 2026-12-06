<?php

namespace App\Filament\App\Support;

use App\Actions\Team\InviteMember;
use App\Enums\CompanyRole;
use App\Models\Company;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Support\Icons\Heroicon;

final class InviteMemberAction
{
    public static function make(): Action
    {
        return Action::make('invite')
            ->label(__('team.invite'))
            ->icon(Heroicon::OutlinedUserPlus)
            ->visible(fn (): bool => self::user()->hasCompanyPermission(self::company(), 'members.invite'))
            ->modalWidth('md')
            ->schema([
                TextInput::make('email')
                    ->label(__('team.fields.email'))
                    ->email()
                    ->required()
                    ->maxLength(255),
                Select::make('role')
                    ->label(__('team.fields.role'))
                    ->options(collect(CompanyRole::invitable())->mapWithKeys(fn (CompanyRole $r) => [$r->value => $r->getLabel()]))
                    ->default(CompanyRole::Staff->value)
                    ->required()
                    ->native(false),
            ])
            ->action(fn (array $data) => TeamActionRunner::run(
                fn () => app(InviteMember::class)(self::company(), self::user(), $data['email'], CompanyRole::from($data['role'])),
                __('team.notifications.invited', ['email' => $data['email']]),
            ));
    }

    private static function company(): Company
    {
        /** @var Company */
        return Filament::getTenant();
    }

    private static function user(): User
    {
        /** @var User */
        return Filament::auth()->user();
    }
}

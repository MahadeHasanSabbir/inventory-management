<?php

namespace App\Filament\App\Resources\CompanyInvitations\Tables;

use App\Actions\Team\InviteMember;
use App\Filament\App\Resources\CompanyInvitations\CompanyInvitationResource;
use App\Filament\App\Support\TeamActionRunner;
use App\Models\Company;
use App\Models\CompanyInvitation;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Facades\Filament;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class CompanyInvitationsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('email')
                    ->label(__('team.fields.email'))
                    ->searchable()
                    ->description(fn (CompanyInvitation $record): string => $record->role->getLabel()),
                TextColumn::make('role')
                    ->label(__('team.fields.role'))
                    ->badge()
                    ->visibleFrom('md'),
                TextColumn::make('inviter.name')
                    ->label(__('team.fields.invited_by'))
                    ->visibleFrom('lg'),
                TextColumn::make('expires_at')
                    ->label(__('team.fields.expires'))
                    ->since()
                    ->color(fn (CompanyInvitation $record): string => $record->isPending() ? 'gray' : 'danger'),
            ])
            ->recordActions([
                Action::make('resend')
                    ->label(__('team.resend'))
                    ->icon(Heroicon::OutlinedPaperAirplane)
                    ->visible(fn (): bool => CompanyInvitationResource::allows('members.invite'))
                    ->action(fn (CompanyInvitation $record) => TeamActionRunner::run(
                        fn () => app(InviteMember::class)(self::company(), self::user(), $record->email, $record->role),
                        __('team.notifications.invited', ['email' => $record->email]),
                    )),
                DeleteAction::make()
                    ->label(__('team.revoke')),
            ])
            ->emptyStateHeading(__('team.no_invitations'));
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

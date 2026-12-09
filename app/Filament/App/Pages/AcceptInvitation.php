<?php

namespace App\Filament\App\Pages;

use App\Actions\Team\AcceptInvitation as AcceptInvitationAction;
use App\Actions\Team\TeamActionException;
use App\Models\Company;
use App\Models\CompanyInvitation;
use App\Models\User;
use App\Support\Errors\UserFacingException;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Pages\SimplePage;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Livewire\Attributes\Locked;

/**
 * Landing page for the emailed invitation link. Registered as an
 * authenticated panel route, so guests log in or register first and come back.
 * Accepting needs an explicit POST (the button), never just opening the link.
 */
class AcceptInvitation extends SimplePage
{
    #[Locked]
    public string $token = '';

    public ?CompanyInvitation $invitation = null;

    public function mount(string $token): void
    {
        $this->token = $token;
        $this->invitation = CompanyInvitation::findByToken($token);
    }

    public function getTitle(): string
    {
        return __('team.accept.title');
    }

    public function content(Schema $schema): Schema
    {
        $invitation = $this->invitation;

        if ($invitation === null || ! $invitation->isPending()) {
            return $schema->components([
                Text::make(__('team.errors.invitation_invalid')),
            ]);
        }

        /** @var Company $company */
        $company = Company::query()->findOrFail($invitation->company_id);

        return $schema->components([
            Text::make(__('team.accept.body', [
                'company' => $company->name,
                'role' => $invitation->role->getLabel(),
            ])),
            Actions::make([$this->acceptAction()])->fullWidth(),
        ]);
    }

    public function acceptAction(): Action
    {
        return Action::make('accept')
            ->label(__('team.accept.action'))
            ->action(function (): void {
                $invitation = CompanyInvitation::findByToken($this->token);

                /** @var User $user */
                $user = Filament::auth()->user();

                try {
                    if ($invitation === null) {
                        throw new TeamActionException(__('team.errors.invitation_invalid'));
                    }

                    app(AcceptInvitationAction::class)($invitation, $user);
                } catch (TeamActionException|UserFacingException $exception) {
                    Notification::make()->danger()->title($exception->getMessage())->send();

                    return;
                }

                $this->redirect(Filament::getUrl(Company::query()->findOrFail($invitation->company_id)));
            });
    }
}

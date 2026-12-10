<?php

namespace App\Filament\Auth;

use App\Models\User;
use App\Support\Localization\Locales;
use App\Support\Security\BrowserSessions;
use Filament\Actions\Action;
use Filament\Auth\Pages\EditProfile as BaseEditProfile;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Arr;

/**
 * The profile page on both panels: name, email, language and password, MFA,
 * and the browsers the user is signed in on.
 */
class EditProfile extends BaseEditProfile
{
    public function form(Schema $schema): Schema
    {
        return $schema->components([
            $this->getNameFormComponent(),
            $this->getEmailFormComponent(),
            Select::make('locale')
                ->label(__('profile.language'))
                ->helperText(__('profile.language_help'))
                ->options(fn (): array => Locales::options())
                ->placeholder(__('profile.language_company_default'))
                ->native(false),
            $this->getPasswordFormComponent(),
            $this->getPasswordConfirmationFormComponent(),
            $this->getCurrentPasswordFormComponent(),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            $this->getFormContentComponent(),
            ...Arr::wrap($this->getMultiFactorAuthenticationContentComponent()),
            $this->getBrowserSessionsComponent(),
        ]);
    }

    protected function getBrowserSessionsComponent(): Component
    {
        return Section::make(__('security.sessions.title'))
            ->description(__('security.sessions.description'))
            ->compact()
            ->secondary()
            ->visible(BrowserSessions::available())
            ->schema(fn (): array => collect(BrowserSessions::for($this->profileUser(), session()->getId()))
                ->map(fn (array $session, int $index): TextEntry => TextEntry::make('session_'.$index)
                    ->label($session['device'])
                    ->state(collect([
                        $session['ip'],
                        $session['current'] ? __('security.sessions.this_device') : __('security.sessions.last_active', ['time' => $session['last_active']->diffForHumans()]),
                    ])->filter()->implode(' · '))
                    ->badge($session['current'])
                    ->color($session['current'] ? 'success' : 'gray'))
                ->all())
            ->footerActions([$this->logoutOtherSessionsAction()]);
    }

    protected function logoutOtherSessionsAction(): Action
    {
        return Action::make('logoutOtherSessions')
            ->label(__('security.sessions.logout_others'))
            ->icon(Heroicon::OutlinedArrowRightStartOnRectangle)
            ->color('gray')
            ->modalHeading(__('security.sessions.logout_others'))
            ->modalDescription(__('security.sessions.logout_others_help'))
            ->modalSubmitActionLabel(__('security.sessions.logout_others'))
            ->schema([
                TextInput::make('password')
                    ->label(__('security.sessions.password'))
                    ->password()
                    ->revealable()
                    ->currentPassword()
                    ->required(),
            ])
            ->action(function (array $data): void {
                BrowserSessions::logoutOthers($this->profileUser(), $data['password'], session()->getId());

                Notification::make()->success()->title(__('security.sessions.logged_out'))->send();
            });
    }

    private function profileUser(): User
    {
        $user = $this->getUser();

        abort_unless($user instanceof User, 403);

        return $user;
    }
}

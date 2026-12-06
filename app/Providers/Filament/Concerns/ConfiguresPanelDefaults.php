<?php

namespace App\Providers\Filament\Concerns;

use App\Http\Middleware\SetLocale;
use App\Support\Localization\Locales;
use Filament\Actions\Action;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Auth\MultiFactor\Email\EmailAuthentication;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Panel;
use Filament\Support\Icons\Heroicon;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

/**
 * Settings both panels share: middleware stack, MFA providers, language menu
 * and the mobile-friendly layout options.
 */
trait ConfiguresPanelDefaults
{
    protected function applyDefaults(Panel $panel): Panel
    {
        return $panel
            ->brandName(fn (): string => config('app.name'))
            ->sidebarCollapsibleOnDesktop()
            ->multiFactorAuthentication([
                AppAuthentication::make()
                    ->brandName(config('app.name'))
                    ->recoverable(),
                EmailAuthentication::make(),
            ])
            ->userMenuItems($this->localeMenuItems())
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            // Persistent so Livewire updates (table actions, modals) keep the language.
            ->middleware([SetLocale::class], isPersistent: true);
    }

    /**
     * @return list<Action>
     */
    protected function localeMenuItems(): array
    {
        $items = [];

        foreach (Locales::options() as $code => $name) {
            $items[] = Action::make('locale-'.$code)
                ->label($name)
                ->icon(Heroicon::OutlinedLanguage)
                ->url(fn (): string => route('locale.switch', $code))
                ->postToUrl()
                ->hidden(fn (): bool => app()->getLocale() === $code);
        }

        return $items;
    }
}

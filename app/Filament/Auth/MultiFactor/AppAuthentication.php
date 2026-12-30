<?php

namespace App\Filament\Auth\MultiFactor;

use Filament\Actions\Action;
use Filament\Auth\MultiFactor\App\AppAuthentication as BaseAppAuthentication;

/**
 * Filament's authenticator-app provider, with "Set up" shown as a button
 * instead of a plain link so it reads as the next step.
 */
class AppAuthentication extends BaseAppAuthentication
{
    /**
     * @return array<Action>
     */
    public function getActions(): array
    {
        return array_map(
            fn (Action $action): Action => $action->getName() === 'setUpAppAuthentication' ? $action->button() : $action,
            parent::getActions(),
        );
    }
}

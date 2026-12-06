<?php

namespace App\Filament\Auth\MultiFactor;

use Filament\Actions\Action;
use Filament\Auth\MultiFactor\Email\EmailAuthentication as BaseEmailAuthentication;

/**
 * Filament's email-code provider, with "Set up" shown as a button instead of
 * a plain link so it reads as the next step.
 */
class EmailAuthentication extends BaseEmailAuthentication
{
    /**
     * @return array<Action>
     */
    public function getActions(): array
    {
        return array_map(
            fn (Action $action): Action => $action->getName() === 'setUpEmailAuthentication' ? $action->button() : $action,
            parent::getActions(),
        );
    }
}

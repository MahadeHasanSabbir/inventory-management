<?php

namespace App\Filament\App\Support;

use App\Support\Errors\UserFacingException;
use Closure;
use Filament\Notifications\Notification;
use Filament\Support\Exceptions\Halt;

/**
 * Runs a domain action (stock, purchasing...) from the panel: success shows a
 * notification; a broken business rule (not enough stock, order not open...)
 * is shown to the user and stops the action instead of failing the request.
 */
final class DomainActionRunner
{
    /**
     * @throws Halt when the action is refused
     */
    public static function run(Closure $action, string $success): void
    {
        try {
            $action();
        } catch (UserFacingException $exception) {
            Notification::make()->danger()->title($exception->getMessage())->persistent()->send();

            throw new Halt;
        }

        Notification::make()->success()->title($success)->send();
    }
}

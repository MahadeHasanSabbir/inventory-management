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
     * @param  Closure(): mixed  $action
     * @param  string|Closure(mixed): string  $success  the message, or one made from the action's result
     * @return mixed the action's result
     *
     * @throws Halt when the action is refused
     */
    public static function run(Closure $action, string|Closure $success): mixed
    {
        try {
            $result = $action();
        } catch (UserFacingException $exception) {
            Notification::make()->danger()->title($exception->getMessage())->persistent()->send();

            throw new Halt;
        }

        Notification::make()->success()->title($success instanceof Closure ? $success($result) : $success)->send();

        return $result;
    }
}

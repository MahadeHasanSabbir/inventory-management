<?php

namespace App\Filament\App\Support;

use App\Actions\Team\TeamActionException;
use App\Support\Errors\UserFacingException;
use Closure;
use Filament\Notifications\Notification;
use Filament\Support\Exceptions\Halt;

/**
 * Runs a team action from a Filament action and turns rule violations into a
 * danger notification instead of an error page.
 */
final class TeamActionRunner
{
    public static function run(Closure $callback, string $successTitle): void
    {
        try {
            $callback();
        } catch (TeamActionException|UserFacingException $exception) {
            Notification::make()->danger()->title($exception->getMessage())->send();

            throw new Halt;
        }

        Notification::make()->success()->title($successTitle)->send();
    }
}

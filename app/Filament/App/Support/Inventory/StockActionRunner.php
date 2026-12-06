<?php

namespace App\Filament\App\Support\Inventory;

use App\Services\Inventory\StockException;
use Closure;
use Filament\Notifications\Notification;
use Filament\Support\Exceptions\Halt;

/**
 * Runs a stock action from the panel: success shows a notification; a stock
 * rule violation (not enough stock, wrong serial...) is shown to the user and
 * stops the action instead of failing the request.
 */
final class StockActionRunner
{
    /**
     * @throws Halt when the action is refused
     */
    public static function run(Closure $action, string $success): void
    {
        try {
            $action();
        } catch (StockException $exception) {
            Notification::make()->danger()->title($exception->getMessage())->persistent()->send();

            throw new Halt;
        }

        Notification::make()->success()->title($success)->send();
    }
}

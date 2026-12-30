<?php

namespace App\Services\Inventory;

use Closure;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Lets only StockService write stock tables. Models using WrittenByStockService
 * refuse to save or delete outside StockWriteGuard::allow(), and an arch test
 * keeps allow() private to StockService.
 */
final class StockWriteGuard
{
    private static int $depth = 0;

    /**
     * @template TReturn
     *
     * @param  Closure(): TReturn  $callback
     * @return TReturn
     */
    public static function allow(Closure $callback): mixed
    {
        self::$depth++;

        try {
            return $callback();
        } finally {
            self::$depth--;
        }
    }

    public static function check(Model $model): void
    {
        if (self::$depth === 0) {
            throw new LogicException('['.$model::class.'] is written only by '.StockService::class.'.');
        }
    }
}

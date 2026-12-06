<?php

namespace App\Models\Concerns;

use App\Services\Inventory\StockWriteGuard;
use Illuminate\Database\Eloquent\Model;

/**
 * Stock state is changed only through StockService, so every change has a
 * matching ledger movement. Direct saves and deletes throw.
 *
 * @mixin Model
 */
trait WrittenByStockService
{
    public static function bootWrittenByStockService(): void
    {
        static::saving(fn (Model $model) => StockWriteGuard::check($model));
        static::deleting(fn (Model $model) => StockWriteGuard::check($model));
    }
}

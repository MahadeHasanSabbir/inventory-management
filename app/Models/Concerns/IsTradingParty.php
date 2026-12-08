<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Model;

/**
 * For the companies' trading parties (suppliers, customers): a name, an
 * optional short code and a currency, tidied on saving.
 *
 * @property string $name
 * @property string|null $code
 * @property string $currency
 *
 * @phpstan-require-extends Model
 */
trait IsTradingParty
{
    public static function bootIsTradingParty(): void
    {
        static::saving(function (Model $party): void {
            /** @var self $party */
            $party->name = trim($party->name);
            $party->code = filled($party->code) ? strtoupper(trim($party->code)) : null;
            $party->currency = strtoupper($party->currency);
        });
    }

    /**
     * "Name (CODE)", or just the name.
     */
    public function label(): string
    {
        return $this->code === null ? $this->name : "{$this->name} ({$this->code})";
    }
}

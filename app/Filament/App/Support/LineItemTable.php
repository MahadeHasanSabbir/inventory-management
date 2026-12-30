<?php

namespace App\Filament\App\Support;

use Closure;
use Filament\Infolists\Components\Entry;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn;

/**
 * Table columns for a RepeatableEntry, taken from its entries. Wide screens
 * show the columns' headers; on phones Filament stacks each row and shows the
 * entries' own labels. Building one from the other keeps a label in one place.
 *
 * Use: RepeatableEntry::make('items')->table(LineItemTable::columns())->schema([...labelled entries]).
 */
final class LineItemTable
{
    public static function columns(): Closure
    {
        return fn (RepeatableEntry $component): array => array_values(array_map(
            fn (Entry $entry): TableColumn => TableColumn::make($entry->getLabel() ?? '')->alignment($entry->getAlignment()),
            array_filter((array) $component->getDefaultChildComponents(), fn (mixed $child): bool => $child instanceof Entry),
        ));
    }
}

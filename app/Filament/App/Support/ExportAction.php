<?php

namespace App\Filament\App\Support;

use App\Support\Reports\SpreadsheetExport;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Support\Icons\Heroicon;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * "Export": asks Excel or CSV, then downloads what $download streams for
 * that format (see SpreadsheetExport). Runs in the request, as the user and
 * company, so exports see exactly what the screen does.
 */
final class ExportAction
{
    /**
     * @param  Closure(string $format): StreamedResponse  $download
     */
    public static function make(Closure $download): Action
    {
        return Action::make('export')
            ->label(__('reports.export.action'))
            ->icon(Heroicon::OutlinedArrowDownTray)
            ->color('gray')
            ->modalWidth('sm')
            ->modalSubmitActionLabel(__('reports.export.download'))
            ->schema([
                Select::make('format')
                    ->label(__('reports.export.format'))
                    ->options(collect(SpreadsheetExport::FORMATS)->mapWithKeys(fn (string $format): array => [$format => __('reports.export.'.$format)])->all())
                    ->default(SpreadsheetExport::FORMATS[0])
                    ->selectablePlaceholder(false)
                    ->required(),
            ])
            ->action(fn (array $data): StreamedResponse => $download((string) $data['format']));
    }
}

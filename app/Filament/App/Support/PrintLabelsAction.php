<?php

namespace App\Filament\App\Support;

use App\Http\Controllers\LabelSheetController;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Support\Labels\LabelFormat;
use App\Support\Labels\LabelSheet;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Livewire\Component;

/**
 * "Print labels": collects the label options, then opens the label PDF.
 */
final class PrintLabelsAction
{
    /**
     * For one product (edit page), choosing which variants to print.
     */
    public static function make(): Action
    {
        return Action::make('printLabels')
            ->label(__('catalog.labels.print'))
            ->icon(Heroicon::OutlinedPrinter)
            ->color('gray')
            ->modalSubmitActionLabel(__('catalog.labels.open'))
            ->schema(fn (Product $record): array => [
                CheckboxList::make('variants')
                    ->label(__('catalog.sections.variants'))
                    ->options($record->variants->mapWithKeys(fn (ProductVariant $variant): array => [
                        $variant->id => $variant->sku.($variant->optionsLabel() !== null ? ' · '.$variant->optionsLabel() : ''),
                    ])->all())
                    ->default($record->variants->modelKeys())
                    ->bulkToggleable()
                    ->required(),
                ...self::optionFields(),
            ])
            ->action(function (Product $record, array $data, Component $livewire): void {
                self::open($livewire, array_map('intval', $data['variants']), $data);
            });
    }

    /**
     * For selected products in the table: every active variant of each.
     */
    public static function bulk(): BulkAction
    {
        return BulkAction::make('printLabels')
            ->label(__('catalog.labels.print'))
            ->icon(Heroicon::OutlinedPrinter)
            ->modalSubmitActionLabel(__('catalog.labels.open'))
            ->schema(self::optionFields())
            ->deselectRecordsAfterCompletion()
            ->action(
                /** @param Collection<int, Product> $records */
                function (Collection $records, array $data, Component $livewire): void {
                    $ids = ProductVariant::query()
                        ->whereIn('product_id', $records->map(fn (Product $product): int => $product->id)->all())
                        ->where('is_active', true)
                        ->orderBy('product_id')
                        ->orderBy('id')
                        ->pluck('id')
                        ->all();

                    self::open($livewire, $ids, $data);
                });
    }

    /**
     * @return list<mixed>
     */
    private static function optionFields(): array
    {
        return [
            Select::make('format')
                ->label(__('catalog.labels.format'))
                ->options(LabelFormat::class)
                ->default(LabelFormat::A4x24)
                ->required()
                ->native(false),
            TextInput::make('copies')
                ->label(__('catalog.labels.copies'))
                ->integer()
                ->inputMode('numeric')
                ->minValue(1)
                ->maxValue(500)
                ->default(1)
                ->required(),
            Toggle::make('show_price')
                ->label(__('catalog.labels.show_price'))
                ->default(true),
        ];
    }

    /**
     * @param  list<int>  $variantIds
     * @param  array<string, mixed>  $data
     */
    private static function open(Component $livewire, array $variantIds, array $data): void
    {
        $copies = (int) $data['copies'];

        if ($variantIds === []) {
            Notification::make()->warning()->title(__('catalog.labels.none'))->send();

            return;
        }

        if (count($variantIds) * $copies > LabelSheet::MAX_LABELS || count($variantIds) > 500) {
            Notification::make()
                ->danger()
                ->title(__('catalog.labels.too_many', ['max' => LabelSheet::MAX_LABELS]))
                ->send();

            return;
        }

        $format = $data['format'] instanceof LabelFormat ? $data['format'] : LabelFormat::from($data['format']);

        $livewire->redirect(LabelSheetController::url(
            Tenant::company(),
            array_fill_keys($variantIds, $copies),
            $format,
            (bool) $data['show_price'],
        ));
    }
}

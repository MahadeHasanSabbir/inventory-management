<?php

namespace App\Filament\App\Resources\ReorderSuggestions\Pages;

use App\Filament\App\Resources\ReorderSuggestions\ReorderSuggestionResource;
use App\Filament\App\Support\Tenant;
use App\Jobs\ComputeVariantMetrics;
use App\Models\PurchaseOrder;
use App\Models\VariantMetric;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Carbon;

class ListReorderSuggestions extends ListRecords
{
    protected static string $resource = ReorderSuggestionResource::class;

    public function getTitle(): string|Htmlable
    {
        return __('purchasing.reorder.title');
    }

    public function getSubheading(): string|Htmlable|null
    {
        $computedAt = VariantMetric::query()->max('computed_at');

        if ($computedAt === null) {
            return __('purchasing.reorder.never');
        }

        return __('purchasing.reorder.subheading', [
            'time' => Carbon::parse((string) $computedAt)->diffForHumans(),
            'review' => Tenant::company()->reorderReviewDays(),
        ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('recalculate')
                ->label(__('purchasing.reorder.actions.recalculate'))
                ->icon(Heroicon::OutlinedArrowPath)
                ->color('gray')
                ->authorize(fn (): bool => Tenant::user()->can('create', PurchaseOrder::class))
                // Queued (one at a time per company): a large catalogue takes too long for a request.
                ->action(function (): void {
                    ComputeVariantMetrics::dispatch(Tenant::company()->id);

                    Notification::make()->success()->title(__('purchasing.reorder.notifications.recalculating'))->send();
                }),
        ];
    }
}

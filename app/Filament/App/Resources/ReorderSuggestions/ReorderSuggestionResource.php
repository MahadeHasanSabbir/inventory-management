<?php

namespace App\Filament\App\Resources\ReorderSuggestions;

use App\Actions\Purchasing\CreateReorderPurchaseOrders;
use App\Filament\App\Resources\PurchaseOrders\PurchaseOrderResource;
use App\Filament\App\Resources\ReorderSuggestions\Pages\ListReorderSuggestions;
use App\Filament\App\Support\DomainActionRunner;
use App\Filament\App\Support\Tenant;
use App\Models\ProductVariant;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\VariantMetric;
use App\Support\Inventory\Quantity;
use BackedEnum;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\Select;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * What to buy: the nightly forecast per item and warehouse, with the
 * suggested quantity, and a bulk action that turns the selected rows into
 * draft purchase orders delivered to those warehouses.
 */
class ReorderSuggestionResource extends Resource
{
    protected static ?string $model = VariantMetric::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedLightBulb;

    protected static ?int $navigationSort = 12;

    protected static ?string $slug = 'reorder-suggestions';

    public static function getNavigationGroup(): ?string
    {
        return __('navigation.purchasing');
    }

    public static function getNavigationLabel(): string
    {
        return __('purchasing.reorder.navigation');
    }

    public static function getModelLabel(): string
    {
        return __('purchasing.reorder.title');
    }

    public static function getPluralModelLabel(): string
    {
        return __('purchasing.reorder.title');
    }

    public static function getNavigationBadge(): ?string
    {
        $count = VariantMetric::whereNeedsReorder(VariantMetric::query())->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): string
    {
        return 'warning';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return __('purchasing.reorder.badge');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['variant.product', 'variant.preferredSupplier', 'warehouse']))
            // Soonest to run out first; items that do not sell last.
            ->defaultSort(fn (Builder $query) => $query->orderByRaw('days_of_cover is null')->orderBy('days_of_cover')->orderByDesc('suggested_reorder_qty'))
            ->columns([
                TextColumn::make('item')
                    ->label(__('inventory.fields.item'))
                    ->state(fn (VariantMetric $record): string => $record->variant->displayName())
                    ->description(fn (VariantMetric $record): string => $record->variant->sku)
                    ->wrap()
                    ->searchable(query: fn (Builder $query, string $search) => $query
                        ->whereHas('variant', fn (Builder $variant) => ProductVariant::whereMatching($variant, $search))),
                TextColumn::make('warehouse.name')
                    ->label(__('inventory.fields.warehouse'))
                    ->visibleFrom('sm'),
                TextColumn::make('variant.preferredSupplier.name')
                    ->label(__('purchasing.fields.preferred_supplier'))
                    ->placeholder(__('purchasing.none'))
                    ->visibleFrom('lg'),
                TextColumn::make('velocity')
                    ->label(__('purchasing.reorder.fields.velocity'))
                    ->formatStateUsing(fn ($state): string => Quantity::format($state))
                    ->description(fn (VariantMetric $record): string => __('purchasing.reorder.fields.velocity_detail', [
                        'short' => Quantity::format($record->velocity_30d),
                        'long' => Quantity::format($record->velocity_90d),
                    ]))
                    ->alignEnd()
                    ->sortable()
                    ->visibleFrom('md'),
                TextColumn::make('available')
                    ->label(__('purchasing.reorder.fields.available'))
                    ->formatStateUsing(fn ($state): string => Quantity::format($state))
                    ->alignEnd()
                    ->visibleFrom('sm'),
                TextColumn::make('on_order')
                    ->label(__('purchasing.reorder.fields.on_order'))
                    ->tooltip(__('purchasing.reorder.help.on_order'))
                    ->formatStateUsing(fn ($state): string => Quantity::format($state))
                    ->alignEnd()
                    ->visibleFrom('md'),
                TextColumn::make('days_of_cover')
                    ->label(__('purchasing.reorder.fields.days_of_cover'))
                    ->formatStateUsing(fn ($state): string => __('purchasing.reorder.days', ['count' => Quantity::format($state)]))
                    ->description(fn (VariantMetric $record): string => __('purchasing.reorder.fields.lead_time').': '.__('purchasing.reorder.days', ['count' => $record->lead_time_days]))
                    ->color(fn (VariantMetric $record): ?string => $record->runsOutBeforeDelivery() ? 'danger' : null)
                    ->placeholder(__('purchasing.none'))
                    ->alignEnd()
                    ->sortable()
                    ->visibleFrom('sm'),
                TextColumn::make('suggested_reorder_qty')
                    ->label(__('purchasing.reorder.fields.suggested'))
                    ->formatStateUsing(fn ($state): string => Quantity::format($state))
                    ->weight('bold')
                    ->color(fn (VariantMetric $record): ?string => $record->needsReorder() ? 'warning' : null)
                    ->alignEnd()
                    ->sortable(),
            ])
            ->filters([
                Filter::make('needs_reorder')
                    ->label(__('purchasing.reorder.filters.needs_reorder'))
                    ->default()
                    ->query(fn (Builder $query) => VariantMetric::whereNeedsReorder($query)),
                SelectFilter::make('warehouse_id')
                    ->label(__('inventory.fields.warehouse'))
                    ->relationship('warehouse', 'name'),
                SelectFilter::make('supplier')
                    ->label(__('purchasing.fields.preferred_supplier'))
                    ->options(fn (): array => Supplier::query()->orderBy('name')->pluck('name', 'id')->all())
                    ->query(fn (Builder $query, array $data) => $query->when(
                        filled($data['value'] ?? null),
                        fn (Builder $query) => $query->whereHas('variant', fn (Builder $variant) => $variant->where('preferred_supplier_id', $data['value'])),
                    )),
                Filter::make('no_supplier')
                    ->label(__('purchasing.reorder.filters.no_supplier'))
                    ->query(fn (Builder $query) => $query->whereHas('variant', fn (Builder $variant) => $variant->whereNull('preferred_supplier_id'))),
            ])
            ->checkIfRecordIsSelectableUsing(fn (VariantMetric $record): bool => $record->needsReorder())
            ->toolbarActions([
                self::createOrdersAction(),
            ])
            ->emptyStateHeading(__('purchasing.reorder.empty'))
            ->emptyStateIcon(Heroicon::OutlinedLightBulb);
    }

    private static function createOrdersAction(): BulkAction
    {
        return BulkAction::make('createOrders')
            ->label(__('purchasing.reorder.actions.create_orders'))
            ->icon(Heroicon::OutlinedDocumentPlus)
            ->modalDescription(__('purchasing.reorder.help.create'))
            ->authorize(fn (): bool => Tenant::user()->can('create', PurchaseOrder::class))
            ->schema([
                Select::make('fallback_supplier_id')
                    ->label(__('purchasing.reorder.fields.fallback_supplier'))
                    ->helperText(__('purchasing.reorder.help.fallback_supplier'))
                    ->options(fn (): array => Supplier::query()->where('is_active', true)->orderBy('name')->get()
                        ->mapWithKeys(fn (Supplier $supplier): array => [$supplier->id => $supplier->label()])
                        ->all())
                    ->searchable(),
            ])
            ->deselectRecordsAfterCompletion()
            ->action(
                /** @param  array<string, mixed>  $data */
                function (Collection $records, array $data, CreateReorderPurchaseOrders $create, ListReorderSuggestions $livewire): void {
                    $lines = [];

                    foreach ($records as $metric) {
                        if ($metric instanceof VariantMetric) {
                            $lines[] = $metric->reorderLine();
                        }
                    }

                    $orders = DomainActionRunner::run(
                        fn (): array => $create(
                            $lines,
                            Tenant::user(),
                            filled($data['fallback_supplier_id'] ?? null) ? Supplier::query()->findOrFail($data['fallback_supplier_id']) : null,
                        ),
                        fn (array $orders): string => __('purchasing.reorder.notifications.created', [
                            'numbers' => implode(', ', array_map(fn (PurchaseOrder $order): string => $order->number, $orders)),
                        ]),
                    );

                    $livewire->redirect(count($orders) === 1
                        ? PurchaseOrderResource::getUrl('view', ['record' => $orders[0]])
                        : PurchaseOrderResource::getUrl('index'));
                });
    }

    public static function getPages(): array
    {
        return [
            'index' => ListReorderSuggestions::route('/'),
        ];
    }
}

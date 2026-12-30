<?php

namespace App\Filament\App\Pages\Reports;

use App\Filament\App\Resources\StockLevels\StockLevelResource;
use App\Filament\App\Support\Tenant;
use App\Services\Reports\ExpiryReport;
use App\Support\Inventory\Quantity;
use BackedEnum;
use Filament\Forms\Components\TextInput;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Support\Collection;

/**
 * Lots in stock about to expire (or already expired), soonest first. Open to
 * anyone who can see stock; the value column only to those who see reports.
 */
class ExpiryReportPage extends ReportPage
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static ?int $navigationSort = 30;

    protected static ?string $slug = 'reports/expiry';

    public static function canAccess(): bool
    {
        // Whoever may see stock.
        return StockLevelResource::canViewAny();
    }

    public static function getNavigationLabel(): string
    {
        return __('reports.expiry.navigation');
    }

    public function getTitle(): string
    {
        return __('reports.expiry.title');
    }

    public function table(Table $table): Table
    {
        return $this->reportTable($table)
            ->columns([
                TextColumn::make('label')
                    ->label(__('reports.fields.item'))
                    ->description(fn (array $record): string => $record['detail'])
                    ->sortable()
                    ->wrap(),
                TextColumn::make('lot')
                    ->label(__('reports.fields.lot'))
                    ->sortable()->visibleFrom('md'),
                TextColumn::make('warehouse')
                    ->label(__('reports.fields.warehouse'))
                    ->sortable()
                    ->visibleFrom('md'),
                TextColumn::make('expires_on')
                    ->label(__('reports.fields.expires_on'))
                    ->date()
                    ->description(fn (array $record): string => $record['days_left'] < 0
                        ? __('reports.expiry.expired_ago', ['days' => abs($record['days_left'])])
                        : trans_choice('reports.expiry.days_left', $record['days_left'], ['days' => $record['days_left']]))
                    ->color(fn (array $record): string => $record['days_left'] < 0 ? 'danger' : 'warning')
                    ->sortable(),
                TextColumn::make('quantity')
                    ->label(__('reports.fields.on_hand'))
                    ->formatStateUsing(fn ($state): string => Quantity::format((string) $state))
                    ->sortable()
                    ->alignEnd()->visibleFrom('md'),
                TextColumn::make('value')
                    ->label(__('reports.fields.value'))
                    ->formatStateUsing(fn ($state): string => Tenant::money((string) $state))
                    ->visible(fn (): bool => Tenant::allows('reports.view'))
                    ->sortable()
                    ->alignEnd()
                    ->visibleFrom('lg'),
            ])
            ->filters([
                Filter::make('window')
                    ->schema([
                        TextInput::make('days')
                            ->label(__('reports.fields.within_days'))
                            ->integer()
                            ->minValue(0)
                            ->maxValue(3650)
                            ->default(Tenant::company()->expiryAlertDays()),
                    ])
                    ->indicateUsing(fn (array $data): string => __('reports.expiry.indicator', ['days' => self::daysOf(['window' => $data])])),
                self::warehouseFilter(),
                Filter::make('include_expired')
                    ->label(__('reports.fields.include_expired'))
                    ->toggle()
                    ->default(),
            ])
            ->emptyStateHeading(__('reports.expiry.empty'))
            ->emptyStateIcon(Heroicon::OutlinedCalendarDays);
    }

    protected function rows(array $filters): Collection
    {
        return app(ExpiryReport::class)->rows(self::daysOf($filters), [
            'warehouse_id' => $filters['warehouse_id']['value'] ?? null,
            'include_expired' => (bool) ($filters['include_expired']['isActive'] ?? true),
        ]);
    }

    protected function exportColumns(): array
    {
        return [
            'label' => __('reports.fields.item'),
            'detail' => __('reports.fields.sku'),
            'lot' => __('reports.fields.lot'),
            'warehouse' => __('reports.fields.warehouse'),
            'expires_on' => __('reports.fields.expires_on'),
            'days_left' => __('reports.fields.days_left'),
            'quantity' => __('reports.fields.on_hand'),
            ...(Tenant::allows('reports.view') ? ['value' => __('reports.fields.value').' ('.Tenant::baseCurrency().')'] : []),
        ];
    }

    protected function numericColumns(): array
    {
        return ['days_left', 'quantity', 'value'];
    }

    protected function exportName(): string
    {
        return 'expiring-stock';
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private static function daysOf(array $filters): int
    {
        $days = $filters['window']['days'] ?? null;

        return is_numeric($days) ? max(0, min(3650, (int) $days)) : Tenant::company()->expiryAlertDays();
    }
}

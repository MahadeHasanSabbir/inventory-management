<?php

namespace App\Filament\App\Pages\Reports;

use App\Filament\App\Support\ExportAction;
use App\Filament\App\Support\Tenant;
use App\Models\Warehouse;
use App\Services\Reports\ReportPeriod;
use App\Support\Reports\SpreadsheetExport;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * A report: rows worked out by a report service from the filters above the
 * table, sorted and paged here, and exported as they stand to Excel or CSV.
 *
 * The rows are the current company's only: the report services query through
 * the tenant scope. Filters only narrow them.
 */
abstract class ReportPage extends Page implements HasTable
{
    use InteractsWithTable;

    /**
     * Rows of the last filters asked for, so the totals line and the table
     * share one query per request.
     *
     * @var array{0: string, 1: Collection<int, covariant array<string, mixed>>}|null
     */
    private ?array $memo = null;

    /**
     * The report's rows for the table's filter state. Each has a unique "key".
     *
     * @param  array<string, mixed>  $filters
     * @return Collection<int, covariant array<string, mixed>>
     */
    abstract protected function rows(array $filters): Collection;

    /**
     * Exported columns: row key => heading.
     *
     * @return array<string, string>
     */
    abstract protected function exportColumns(): array;

    /**
     * Keys of exported columns that are numbers.
     *
     * @return list<string>
     */
    abstract protected function numericColumns(): array;

    /**
     * File name of the export, before the date: e.g. "sales-report".
     */
    abstract protected function exportName(): string;

    public static function getNavigationGroup(): ?string
    {
        return __('navigation.reports');
    }

    public static function canAccess(): bool
    {
        return Tenant::allows('reports.view');
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    /**
     * The shared table set-up: rows from rows(), sorted by any column and
     * paged; filters above the table, applied as they change.
     */
    protected function reportTable(Table $table): Table
    {
        return $table
            ->records(fn (?array $filters, ?string $sortColumn, ?string $sortDirection, int $page, int $recordsPerPage): LengthAwarePaginator => $this->paginate(
                $this->sorted($this->memoRows($filters ?? []), $sortColumn, $sortDirection),
                $page,
                $recordsPerPage,
            ))
            ->filtersLayout(FiltersLayout::AboveContentCollapsible)
            ->filtersFormColumns(['default' => 1, 'sm' => 2, 'lg' => 4])
            ->deferFilters(false)
            ->paginated([25, 50, 100])
            ->defaultPaginationPageOption(25)
            ->headerActions([$this->exportAction()]);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Collection<int, covariant array<string, mixed>>
     */
    protected function memoRows(array $filters): Collection
    {
        $hash = serialize($filters);

        if ($this->memo === null || $this->memo[0] !== $hash) {
            $this->memo = [$hash, $this->rows($filters)];
        }

        return $this->memo[1];
    }

    /**
     * The rows for the filters as they are now (for totals and the export).
     *
     * @return Collection<int, covariant array<string, mixed>>
     */
    protected function currentRows(): Collection
    {
        return $this->memoRows($this->tableFilters ?? []);
    }

    protected function exportAction(): Action
    {
        return ExportAction::make(fn (string $format): StreamedResponse => SpreadsheetExport::download(
            $this->exportName(),
            $format,
            $this->exportColumns(),
            $this->sorted($this->currentRows(), $this->getTableSortColumn(), $this->getTableSortDirection()),
            $this->numericColumns(),
        ));
    }

    /**
     * A "from – to" date filter, by default the last $days days.
     */
    protected static function periodFilter(int $days = 30): Filter
    {
        $today = Tenant::company()->today();

        return Filter::make('period')
            ->schema([
                DatePicker::make('from')
                    ->label(__('reports.fields.from'))
                    ->default($today->copy()->subDays($days - 1)->toDateString())
                    ->maxDate($today->toDateString())
                    ->native(false),
                DatePicker::make('until')
                    ->label(__('reports.fields.until'))
                    ->default($today->toDateString())
                    ->native(false),
            ])
            ->columns(2)
            ->columnSpan(['default' => 1, 'sm' => 2])
            ->indicateUsing(function (array $data): ?string {
                if (blank($data['from'] ?? null) && blank($data['until'] ?? null)) {
                    return null;
                }

                $period = self::periodOf(['period' => $data]);

                return $period->from->translatedFormat('j M Y').' – '.$period->to->translatedFormat('j M Y');
            });
    }

    /**
     * The period chosen in periodFilter(): missing ends default to the last
     * 30 days, and reversed dates are swapped.
     *
     * @param  array<string, mixed>  $filters
     */
    protected static function periodOf(array $filters): ReportPeriod
    {
        $today = Tenant::company()->today();
        $until = filled($filters['period']['until'] ?? null) ? (string) $filters['period']['until'] : $today->toDateString();
        $from = filled($filters['period']['from'] ?? null) ? (string) $filters['period']['from'] : ReportPeriod::lastDays($until, 30)->from->toDateString();

        return $from <= $until ? new ReportPeriod($from, $until) : new ReportPeriod($until, $from);
    }

    protected static function warehouseFilter(): SelectFilter
    {
        return SelectFilter::make('warehouse_id')
            ->label(__('reports.fields.warehouse'))
            ->options(fn (): array => Warehouse::query()->orderBy('name')->pluck('name', 'id')->all());
    }

    /**
     * What the rows can be grouped by, the default first; none if the report
     * is not grouped.
     *
     * @return list<string>
     */
    protected static function groupKeys(): array
    {
        return [];
    }

    /**
     * @return array<string, string> group => label
     */
    public static function groups(): array
    {
        return collect(static::groupKeys())
            ->mapWithKeys(fn (string $group): array => [$group => __('reports.groups.'.$group)])
            ->all();
    }

    /**
     * "Show by": picks the group, so it never shows as an active filter.
     */
    protected static function groupFilter(): SelectFilter
    {
        return SelectFilter::make('group')
            ->label(__('reports.fields.group'))
            ->options(static::groups())
            ->default(static::groupKeys()[0] ?? null)
            ->selectablePlaceholder(false)
            ->indicateUsing(fn (): array => []);
    }

    /**
     * The group chosen in groupFilter(), or the default.
     *
     * @param  array<string, mixed>  $filters
     */
    protected static function groupOf(array $filters): string
    {
        $group = $filters['group']['value'] ?? null;

        return in_array($group, static::groupKeys(), true) ? $group : (static::groupKeys()[0] ?? '');
    }

    /**
     * The heading of the first column: what the rows are grouped by now.
     */
    protected function groupLabel(): string
    {
        return static::groups()[static::groupOf($this->tableFilters ?? [])] ?? '';
    }

    /**
     * @param  Collection<int, covariant array<string, mixed>>  $rows
     * @return Collection<int, covariant array<string, mixed>>
     */
    private function sorted(Collection $rows, ?string $column, ?string $direction): Collection
    {
        if (blank($column) || ! $rows->contains(fn (array $row): bool => array_key_exists($column, $row))) {
            return $rows;
        }

        return $rows
            ->sortBy(fn (array $row): mixed => is_numeric($row[$column] ?? null) ? (float) $row[$column] : mb_strtolower((string) ($row[$column] ?? '')), SORT_REGULAR, $direction === 'desc')
            ->values();
    }

    /**
     * @param  Collection<int, covariant array<string, mixed>>  $rows
     * @return LengthAwarePaginator<string, array<string, mixed>>
     */
    private function paginate(Collection $rows, int $page, int $perPage): LengthAwarePaginator
    {
        return new LengthAwarePaginator(
            $rows->forPage($page, $perPage)->keyBy('key'),
            total: $rows->count(),
            perPage: $perPage,
            currentPage: $page,
        );
    }
}

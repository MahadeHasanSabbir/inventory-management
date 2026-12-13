<?php

namespace App\Filament\App\Resources\ActivityLog;

use App\Filament\App\Resources\ActivityLog\Pages\ListActivities;
use App\Filament\App\Support\Tenant;
use App\Filament\Support\DateRangeFilter;
use App\Models\Activity;
use App\Models\Company;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Infolists\Components\KeyValueEntry;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Str;

/**
 * The company's audit trail: who created, changed or deleted what. Read-only.
 */
class ActivityResource extends Resource
{
    protected static ?string $model = Activity::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedFingerPrint;

    protected static ?int $navigationSort = 99;

    protected static ?string $slug = 'activity-log';

    public static function getNavigationGroup(): ?string
    {
        return __('navigation.settings');
    }

    public static function getModelLabel(): string
    {
        return __('activity.entry');
    }

    public static function getPluralModelLabel(): string
    {
        return __('activity.title');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('causer'))
            // created_at, not id: the (company_id, created_at) index serves the sort.
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('created_at')
                    ->label(__('activity.fields.when'))
                    ->dateTime()
                    ->description(fn (Activity $record): string => $record->created_at?->diffForHumans() ?? '')
                    ->sortable(),
                TextColumn::make('event')
                    ->label(__('activity.fields.event'))
                    ->formatStateUsing(fn (?string $state): string => self::eventLabel($state))
                    ->badge()
                    ->color(fn (?string $state): string => match ($state) {
                        'created' => 'success',
                        'deleted' => 'danger',
                        default => 'gray',
                    }),
                TextColumn::make('subject_type')
                    ->label(__('activity.fields.record'))
                    ->formatStateUsing(fn (Activity $record): string => self::subjectLabel($record))->visibleFrom('md'),
                TextColumn::make('causer')
                    ->label(__('activity.fields.by'))
                    ->state(fn (Activity $record): string => self::causerLabel($record))
                    ->visibleFrom('md'),
                TextColumn::make('changed')
                    ->label(__('activity.fields.changed'))
                    ->state(fn (Activity $record): string => implode(', ', array_keys($record->changeRows())))
                    ->limit(60)
                    ->wrap()
                    ->visibleFrom('lg'),
            ])
            ->filters([
                SelectFilter::make('event')
                    ->label(__('activity.fields.event'))
                    ->options(fn (): array => (array) __('activity.events')),
                SelectFilter::make('subject_type')
                    ->label(__('activity.fields.record'))
                    ->options(fn (): array => self::subjectTypeOptions())
                    ->searchable(),
                SelectFilter::make('causer_id')
                    ->label(__('activity.fields.by'))
                    ->options(fn (): array => self::memberOptions())
                    ->query(fn (Builder $query, array $data) => $query->when(
                        $data['value'] ?? null,
                        fn (Builder $query, string $id) => $query->where('causer_type', (new User)->getMorphClass())->where('causer_id', $id),
                    )),
                DateRangeFilter::make(__('activity.fields.when')),
            ])
            ->recordActions([
                Action::make('changes')
                    ->label(__('activity.changes'))
                    ->icon(Heroicon::OutlinedEye)
                    ->color('gray')
                    ->modalHeading(fn (Activity $record): string => self::eventLabel($record->event).' · '.self::subjectLabel($record))
                    ->modalWidth('3xl')
                    ->modalSubmitAction(false)
                    ->schema(fn (Activity $record): array => [
                        KeyValueEntry::make('old')
                            ->label(__('activity.before'))
                            ->state(self::column($record, 'old'))
                            ->visible($record->event !== 'created'),
                        KeyValueEntry::make('new')
                            ->label(__('activity.after'))
                            ->state(self::column($record, 'new'))
                            ->visible($record->event !== 'deleted'),
                    ]),
            ])
            ->emptyStateIcon(Heroicon::OutlinedFingerPrint);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListActivities::route('/'),
        ];
    }

    public static function eventLabel(?string $event): string
    {
        $key = 'activity.events.'.$event;

        return Lang::has($key) ? __($key) : Str::headline((string) $event);
    }

    public static function subjectLabel(Activity $activity): string
    {
        $type = class_basename((string) $activity->subject_type);
        $key = 'activity.subjects.'.Str::snake($type);
        $label = Lang::has($key) ? __($key) : Str::headline($type);

        return $label.' #'.$activity->subject_id;
    }

    public static function causerLabel(Activity $activity): string
    {
        return match (true) {
            $activity->causer instanceof User => $activity->causer->name,
            $activity->causer instanceof Company => __('activity.via_api'),
            default => __('activity.system'),
        };
    }

    /**
     * One side of the change, as displayable strings.
     *
     * @param  'old'|'new'  $side
     * @return array<string, string>
     */
    private static function column(Activity $activity, string $side): array
    {
        return collect($activity->changeRows())
            ->map(fn (array $row): string => match (true) {
                $row[$side] === null => '—',
                is_bool($row[$side]) => $row[$side] ? 'true' : 'false',
                is_scalar($row[$side]) => (string) $row[$side],
                default => (string) json_encode($row[$side], JSON_UNESCAPED_UNICODE),
            })
            ->all();
    }

    /**
     * @return array<string, string> morph class => label
     */
    private static function subjectTypeOptions(): array
    {
        return collect((array) __('activity.subjects'))
            ->mapWithKeys(fn (string $label, string $key): array => ['App\\Models\\'.Str::studly($key) => $label])
            ->sort()
            ->all();
    }

    /**
     * @return array<int, string>
     */
    private static function memberOptions(): array
    {
        return Tenant::company()->users()->orderBy('name')->pluck('name', 'users.id')->all();
    }
}

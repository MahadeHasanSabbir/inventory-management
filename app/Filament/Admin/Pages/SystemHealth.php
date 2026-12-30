<?php

namespace App\Filament\Admin\Pages;

use App\Filament\Admin\Widgets\SystemLoadChart;
use App\Filament\Admin\Widgets\SystemOverview;
use App\Models\FailedJob;
use App\Models\SystemSample;
use App\Support\Monitoring\ErrorLog;
use App\Support\Monitoring\HealthAlerts;
use App\Support\Monitoring\HealthCheck;
use App\Support\Monitoring\HealthChecks;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/**
 * For whoever runs the platform: is every part working, what is the server
 * using, which jobs failed and what went wrong lately.
 */
class SystemHealth extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedServerStack;

    protected static ?int $navigationSort = 50;

    protected static ?string $slug = 'system-health';

    public static function getNavigationGroup(): ?string
    {
        return __('navigation.system');
    }

    public static function getNavigationLabel(): string
    {
        return __('monitoring.title');
    }

    public function getTitle(): string
    {
        return __('monitoring.title');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('testAlert')
                ->label(__('monitoring.alerts.send_test'))
                ->icon(Heroicon::OutlinedEnvelope)
                ->color('gray')
                ->requiresConfirmation()
                ->modalIcon(Heroicon::OutlinedEnvelope)
                ->modalDescription(fn (): string => __(
                    config('monitoring.alerts.enabled') ? 'monitoring.alerts.recipients' : 'monitoring.alerts.recipients_off',
                    ['emails' => implode(', ', app(HealthAlerts::class)->recipients())],
                ))
                ->action(function (): void {
                    match (true) {
                        app(HealthAlerts::class)->sendTest() === 0 => Notification::make()->danger()->title(__('monitoring.alerts.not_sent'))->send(),
                        HealthChecks::mailGoesNowhere() => Notification::make()->warning()->title(__('monitoring.alerts.logged'))->send(),
                        default => Notification::make()->success()->title(__('monitoring.alerts.sent'))->send(),
                    };
                }),
            Action::make('measure')
                ->label(__('monitoring.measure'))
                ->icon(Heroicon::OutlinedArrowPath)
                ->color('gray')
                ->action(function (): void {
                    Artisan::call('app:record-health');
                    $this->dispatch('$refresh')->to(SystemOverview::class);
                    $this->dispatch('$refresh')->to(SystemLoadChart::class);

                    SystemSample::newest()?->cpu_percent === null
                        ? Notification::make()->danger()->title(__('monitoring.not_measured'))->send()
                        : Notification::make()->success()->title(__('monitoring.measured'))->send();
                }),
        ];
    }

    protected function getHeaderWidgets(): array
    {
        return [SystemOverview::class, SystemLoadChart::class];
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('monitoring.checks_title'))
                ->poll('30s')
                ->columns(['default' => 1, 'md' => 2])
                ->schema(fn (): array => array_map(
                    fn (HealthCheck $check): TextEntry => TextEntry::make('check_'.$check->name)
                        ->label(__('monitoring.checks.'.$check->name))
                        ->state($check->status)
                        ->badge()
                        ->helperText($check->detail),
                    app(HealthChecks::class)->run(),
                )),
            EmbeddedTable::make(),
            Section::make(__('monitoring.errors.title'))
                ->description(__('monitoring.errors.description'))
                ->collapsible()
                ->schema(fn (): array => $this->errors()),
            Section::make(__('monitoring.versions.title'))
                ->collapsed()
                ->columns(['default' => 2, 'md' => 4])
                ->schema(fn (): array => $this->versions()),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading(__('monitoring.failed_jobs.title'))
            ->query(FailedJob::query())
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('name')
                    ->label(__('monitoring.failed_jobs.job'))
                    ->state(fn (FailedJob $record): string => $record->name())
                    ->description(fn (FailedJob $record): string => $record->error())
                    ->wrap()
                    // Class names and URLs have no spaces to break at.
                    ->extraAttributes(['style' => 'overflow-wrap: anywhere']),
                TextColumn::make('queue')
                    ->label(__('monitoring.failed_jobs.queue'))
                    ->visibleFrom('lg'),
                TextColumn::make('failed_at')
                    ->label(__('monitoring.failed_jobs.failed_at'))
                    ->since()
                    ->dateTimeTooltip()
                    ->visibleFrom('md'),
            ])
            ->headerActions([
                Action::make('retryAll')
                    ->label(__('monitoring.failed_jobs.retry_all'))
                    ->icon(Heroicon::OutlinedArrowPath)
                    ->color('gray')
                    ->visible(fn (): bool => FailedJob::query()->exists())
                    ->requiresConfirmation()
                    ->action(fn () => $this->queue('retry', 'all')),
            ])
            ->recordActions([
                Action::make('retry')
                    ->label(__('monitoring.failed_jobs.retry'))
                    ->icon(Heroicon::OutlinedArrowPath)
                    ->action(fn (FailedJob $record) => $this->queue('retry', $record->uuid)),
                Action::make('forget')
                    ->label(__('monitoring.failed_jobs.forget'))
                    ->icon(Heroicon::OutlinedTrash)
                    ->color('danger')
                    ->requiresConfirmation()
                    ->action(fn (FailedJob $record) => $this->queue('forget', $record->uuid)),
            ])
            ->emptyStateIcon(Heroicon::OutlinedCheckCircle)
            ->emptyStateHeading(__('monitoring.failed_jobs.none'));
    }

    private function queue(string $command, string $id): void
    {
        Artisan::call('queue:'.$command, ['id' => [$id]]);

        Notification::make()->success()->title(__('monitoring.failed_jobs.done.'.$command))->send();
    }

    /**
     * @return list<TextEntry>
     */
    private function errors(): array
    {
        $errors = ErrorLog::newest();

        if ($errors === []) {
            return [TextEntry::make('no_errors')->hiddenLabel()->state(__('monitoring.errors.none'))];
        }

        return array_map(
            fn (array $error, int $index): TextEntry => TextEntry::make('error_'.$index)
                ->label($error['at'].' · '.$error['level'])
                ->state($error['message']),
            $errors,
            array_keys($errors),
        );
    }

    /**
     * @return list<TextEntry>
     */
    private function versions(): array
    {
        return collect([
            'app' => app()->environment(),
            'php' => PHP_VERSION,
            'laravel' => app()->version(),
            'database' => DB::connection()->getServerVersion(),
            'server' => gethostname() ?: '–',
            'os' => php_uname('s').' '.php_uname('r'),
            'cache' => config('cache.default'),
            'queue' => config('queue.default'),
        ])->map(fn (string $value, string $name): TextEntry => TextEntry::make('version_'.$name)
            ->label(__('monitoring.versions.'.$name))
            ->state($value))
            ->values()
            ->all();
    }
}

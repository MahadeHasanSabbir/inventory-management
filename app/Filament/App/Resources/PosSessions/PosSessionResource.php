<?php

namespace App\Filament\App\Resources\PosSessions;

use App\Actions\Pos\ClosePosSession;
use App\Enums\PaymentMethod;
use App\Filament\App\Resources\PosSessions\Pages\ListPosSessions;
use App\Filament\App\Resources\PosSessions\Pages\ViewPosSession;
use App\Filament\App\Resources\PosSessions\RelationManagers\OrdersRelationManager;
use App\Filament\App\Support\DomainActionRunner;
use App\Filament\App\Support\Forms\MoneyInput;
use App\Filament\App\Support\Tenant;
use App\Models\PosRegister;
use App\Models\PosSession;
use App\Support\Money\MoneyFormatter;
use BackedEnum;
use Brick\Money\Money;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Till shifts: what was taken by each payment method, and the cash counted
 * at closing against what was expected. Sessions are opened and closed at
 * the till; a manager can close one left open from here.
 */
class PosSessionResource extends Resource
{
    protected static ?string $model = PosSession::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClock;

    protected static ?int $navigationSort = 50;

    protected static ?string $recordTitleAttribute = 'number';

    public static function getNavigationGroup(): ?string
    {
        return __('navigation.sales');
    }

    public static function getModelLabel(): string
    {
        return __('pos.session');
    }

    public static function getPluralModelLabel(): string
    {
        return __('pos.sessions');
    }

    /**
     * Close a session with the cash count: at the till, and from a session's
     * page for one left open. $session gives the session (null: nothing to
     * close); $closed runs after it closed.
     *
     * @param  Closure(): ?PosSession  $session
     * @param  Closure(PosSession): void  $closed
     */
    public static function closeAction(string $name, Closure $session, Closure $closed): Action
    {
        return Action::make($name)
            ->label(__('pos.actions.close_session'))
            ->icon(Heroicon::OutlinedLockClosed)
            ->modalWidth(Width::Medium)
            ->schema(fn (): array => ($open = $session()) === null ? [] : [
                Text::make(__('pos.help.expected_cash', ['amount' => MoneyFormatter::format($open->expectedCash())])),
                MoneyInput::make('counted_cash', $open->currency)
                    ->label(__('pos.fields.counted_cash'))
                    ->required(),
                Textarea::make('closing_note')
                    ->label(__('pos.fields.closing_note'))
                    ->rows(2)
                    ->maxLength(1000),
            ])
            ->action(function (array $data) use ($session, $closed): void {
                $open = $session();

                if ($open === null) {
                    return;
                }

                $closed(DomainActionRunner::run(
                    fn (): PosSession => app(ClosePosSession::class)($open, Tenant::user(), $data['counted_cash'], $data['closing_note'] ?? null),
                    __('pos.notifications.closed'),
                ));
            });
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make()
                    ->columns(['default' => 1, 'sm' => 2, 'lg' => 4])
                    ->schema([
                        TextEntry::make('number')->label(__('sales.fields.number'))->weight('bold'),
                        TextEntry::make('register.name')->label(__('pos.register')),
                        TextEntry::make('cashier.name')->label(__('pos.fields.cashier')),
                        TextEntry::make('status')
                            ->label(__('sales.fields.status'))
                            ->state(fn (PosSession $record): string => $record->isOpen() ? __('pos.open') : __('pos.closed'))
                            ->badge()
                            ->color(fn (PosSession $record): string => $record->isOpen() ? 'success' : 'gray'),
                        TextEntry::make('opened_at')->label(__('pos.fields.opened_at'))->dateTime(),
                        TextEntry::make('closed_at')->label(__('pos.fields.closed_at'))->dateTime()->placeholder(__('sales.none')),
                        TextEntry::make('closer.name')->label(__('pos.fields.closed_by'))->placeholder(__('sales.none')),
                        TextEntry::make('closing_note')->label(__('pos.fields.closing_note'))->placeholder(__('sales.none')),
                    ]),
                Section::make(__('pos.takings'))
                    ->columns(['default' => 1, 'sm' => 2, 'lg' => 4])
                    ->schema([
                        TextEntry::make('opening_cash')
                            ->label(__('pos.fields.opening_cash'))
                            ->state(fn (PosSession $record): string => MoneyFormatter::format($record->opening_cash)),
                        TextEntry::make('by_method')
                            ->label(__('pos.fields.by_method'))
                            ->state(fn (PosSession $record): array => self::takingsLines($record))
                            ->listWithLineBreaks()
                            ->placeholder(__('pos.help.no_sales')),
                        TextEntry::make('expected_cash')
                            ->label(__('pos.fields.expected_cash'))
                            ->state(fn (PosSession $record): string => MoneyFormatter::format($record->expected_cash ?? $record->expectedCash())),
                        TextEntry::make('counted_cash')
                            ->label(__('pos.fields.counted_cash'))
                            ->state(fn (PosSession $record): ?string => $record->counted_cash === null ? null : MoneyFormatter::format($record->counted_cash))
                            ->belowContent(fn (PosSession $record): ?string => self::differenceLabel($record->cashDifference()))
                            ->placeholder(__('sales.none'))
                            ->weight('bold'),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['register', 'cashier'])->withCount('orders'))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('number')
                    ->label(__('sales.fields.number'))
                    ->searchable()
                    ->weight('bold')
                    ->description(fn (PosSession $record): string => $record->register->name),
                TextColumn::make('cashier.name')->label(__('pos.fields.cashier'))->visibleFrom('sm'),
                TextColumn::make('opened_at')->label(__('pos.fields.opened_at'))->dateTime()->sortable()->visibleFrom('md'),
                TextColumn::make('closed_at')
                    ->label(__('pos.fields.closed_at'))
                    ->dateTime()
                    ->placeholder(__('pos.open'))
                    ->visibleFrom('md'),
                TextColumn::make('orders_count')->label(__('pos.fields.sales'))->alignEnd()->visibleFrom('md'),
                TextColumn::make('difference')
                    ->label(__('pos.fields.difference'))
                    ->state(fn (PosSession $record): ?string => self::differenceLabel($record->cashDifference()))
                    ->color(fn (PosSession $record): ?string => self::differenceColor($record->cashDifference()))
                    ->placeholder(__('sales.none'))
                    ->alignEnd(),
            ])
            ->filters([
                TernaryFilter::make('open')
                    ->label(__('pos.open'))
                    ->queries(
                        true: fn (Builder $query) => PosSession::whereOpen($query),
                        false: fn (Builder $query) => $query->whereNotNull('closed_at'),
                    ),
                SelectFilter::make('pos_register_id')
                    ->label(__('pos.register'))
                    ->options(fn (): array => PosRegister::query()->orderBy('name')->pluck('name', 'id')->all()),
            ])
            ->recordActions([
                ViewAction::make(),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            OrdersRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPosSessions::route('/'),
            'view' => ViewPosSession::route('/{record}'),
        ];
    }

    /**
     * "Cash 1,200.00", one per payment method used.
     *
     * @return list<string>
     */
    private static function takingsLines(PosSession $session): array
    {
        $lines = [];

        foreach ($session->takingsByMethod() as $method => $amount) {
            $lines[] = PaymentMethod::from($method)->getLabel().': '.MoneyFormatter::format($amount);
        }

        return $lines;
    }

    private static function differenceLabel(?Money $difference): ?string
    {
        return match (true) {
            $difference === null => null,
            $difference->isZero() => __('pos.balanced'),
            $difference->isNegative() => __('pos.short', ['amount' => MoneyFormatter::format($difference->abs())]),
            default => __('pos.over', ['amount' => MoneyFormatter::format($difference)]),
        };
    }

    private static function differenceColor(?Money $difference): ?string
    {
        return match (true) {
            $difference === null, $difference->isZero() => null,
            $difference->isNegative() => 'danger',
            default => 'warning',
        };
    }
}

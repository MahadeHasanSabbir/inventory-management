<?php

namespace App\Filament\Admin\Resources\BlockedIps;

use App\Enums\IpBlockReason;
use App\Filament\Admin\Resources\BlockedIps\Pages\ManageBlockedIps;
use App\Filament\Admin\Support\BlockIpForm;
use App\Models\BlockedIp;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Addresses the site refuses, blocked by hand or after an attack.
 */
class BlockedIpResource extends Resource
{
    protected static ?string $model = BlockedIp::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedNoSymbol;

    protected static ?int $navigationSort = 60;

    protected static ?string $slug = 'blocked-ips';

    public static function getNavigationGroup(): ?string
    {
        return __('navigation.system');
    }

    public static function getModelLabel(): string
    {
        return __('security.blocked_ips.title_singular');
    }

    public static function getPluralModelLabel(): string
    {
        return __('security.blocked_ips.title');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components(BlockIpForm::components());
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('blocker:id,name'))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('address')
                    ->label(__('security.blocked_ips.fields.address'))
                    ->description(fn (BlockedIp $record): ?string => $record->note)
                    ->copyable()
                    ->searchable(),
                TextColumn::make('reason')
                    ->label(__('security.blocked_ips.fields.reason'))
                    ->badge()
                    ->visibleFrom('md'),
                TextColumn::make('blocked_until')
                    ->label(__('security.blocked_ips.fields.until'))
                    ->state(fn (BlockedIp $record): string => self::ends($record))
                    ->tooltip(fn (BlockedIp $record): ?string => $record->blocked_until?->toDayDateTimeString())
                    ->color(fn (BlockedIp $record): string => $record->isActive() ? 'danger' : 'gray')
                    ->visibleFrom('md'),
                TextColumn::make('blocker.name')
                    ->label(__('security.blocked_ips.fields.by'))
                    ->placeholder(fn (BlockedIp $record): string => $record->reason === IpBlockReason::Manual ? '–' : __('security.blocked_ips.automatic'))
                    ->visibleFrom('lg'),
                TextColumn::make('created_at')
                    ->label(__('security.blocked_ips.fields.since'))
                    ->dateTime()
                    ->sortable()
                    ->visibleFrom('lg'),
            ])
            ->filters([
                Filter::make('active')
                    ->label(__('security.blocked_ips.active_only'))
                    ->query(fn (Builder $query): Builder => BlockedIp::whereActive($query))
                    ->toggle()
                    ->default(),
                SelectFilter::make('reason')
                    ->label(__('security.blocked_ips.fields.reason'))
                    ->options(IpBlockReason::class)
                    ->multiple(),
            ])
            ->recordActions([
                DeleteAction::make()
                    ->label(__('security.blocked_ips.unblock'))
                    ->icon(Heroicon::OutlinedLockOpen)
                    ->modalHeading(fn (BlockedIp $record): string => __('security.blocked_ips.unblock_heading', ['address' => $record->address]))
                    ->modalSubmitActionLabel(__('security.blocked_ips.unblock'))
                    ->successNotificationTitle(__('security.blocked_ips.unblocked')),
            ])
            ->emptyStateIcon(Heroicon::OutlinedNoSymbol);
    }

    private static function ends(BlockedIp $record): string
    {
        return match (true) {
            $record->blocked_until === null => __('security.blocked_ips.durations.forever'),
            $record->isActive() => $record->blocked_until->diffForHumans(),
            default => __('security.blocked_ips.ended'),
        };
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageBlockedIps::route('/'),
        ];
    }
}

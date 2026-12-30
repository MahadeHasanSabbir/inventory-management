<?php

namespace App\Filament\App\Resources\DeliveryZones;

use App\Filament\App\Resources\DeliveryZones\Pages\ManageDeliveryZones;
use App\Filament\App\Support\Forms\MoneyInput;
use App\Filament\App\Support\Forms\TranslatableInput;
use App\Models\DeliveryZone;
use App\Support\Money\MoneyFormatter;
use App\Webhooks\WebhookTriggers;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class DeliveryZoneResource extends Resource
{
    protected static ?string $model = DeliveryZone::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTruck;

    protected static ?int $navigationSort = 40;

    protected static ?string $slug = 'delivery-zones';

    public static function getNavigationGroup(): ?string
    {
        return __('navigation.online_shop');
    }

    public static function getModelLabel(): string
    {
        return __('shop.delivery_zone');
    }

    public static function getPluralModelLabel(): string
    {
        return __('shop.delivery_zones');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(['default' => 1, 'md' => 2])
            ->components([
                TranslatableInput::make('name', __('shop.fields.area'), maxLength: 80),
                MoneyInput::make('charge')
                    ->label(__('shop.fields.charge'))
                    ->required(),
                MoneyInput::make('free_from')
                    ->label(__('shop.fields.free_from'))
                    ->helperText(__('shop.help.free_from'))
                    ->default(null),
                TextInput::make('position')
                    ->label(__('catalog.fields.position'))
                    ->integer()
                    ->inputMode('numeric')
                    ->minValue(0)
                    ->maxValue(9999)
                    ->default(0),
                Toggle::make('is_active')->label(__('catalog.fields.active'))->default(true)->inline(false),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('position')
            ->reorderable('position')
            // Reordering updates the rows without model events.
            ->afterReordering(fn () => WebhookTriggers::shopChanged(['shop']))
            ->emptyStateDescription(__('shop.help.delivery_zones'))
            ->columns([
                TextColumn::make('name')->label(__('shop.fields.area'))->wrap(),
                TextColumn::make('charge')
                    ->label(__('shop.fields.charge'))
                    ->formatStateUsing(fn (DeliveryZone $record): string => MoneyFormatter::format($record->charge))
                    ->alignEnd(),
                TextColumn::make('free_from')
                    ->label(__('shop.fields.free_from'))
                    ->formatStateUsing(fn (DeliveryZone $record): string => MoneyFormatter::format($record->free_from))
                    ->placeholder('—')
                    ->alignEnd()
                    ->visibleFrom('md'),
                IconColumn::make('is_active')->label(__('catalog.fields.active'))->boolean()->visibleFrom('sm'),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageDeliveryZones::route('/'),
        ];
    }
}

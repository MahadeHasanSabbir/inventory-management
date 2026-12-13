<?php

namespace App\Filament\App\Resources\Warehouses;

use App\Filament\App\Resources\Warehouses\Pages\ManageWarehouses;
use App\Models\Warehouse;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class WarehouseResource extends Resource
{
    protected static ?string $model = Warehouse::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingStorefront;

    protected static ?int $navigationSort = 80;

    public static function getNavigationGroup(): ?string
    {
        return __('navigation.inventory');
    }

    public static function getModelLabel(): string
    {
        return __('inventory.warehouse');
    }

    public static function getPluralModelLabel(): string
    {
        return __('inventory.warehouses');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(['default' => 1, 'md' => 2])
            ->components([
                TextInput::make('name')
                    ->label(__('inventory.fields.name'))
                    ->required()
                    ->maxLength(120),
                TextInput::make('code')
                    ->label(__('inventory.fields.code'))
                    ->helperText(__('inventory.help.warehouse_code'))
                    ->required()
                    ->maxLength(16)
                    ->alphaDash()
                    ->scopedUnique(ignoreRecord: true),
                Textarea::make('address')
                    ->label(__('inventory.fields.address'))
                    ->rows(2)
                    ->columnSpanFull(),
                Toggle::make('is_default')
                    ->label(__('inventory.fields.default'))
                    ->helperText(__('inventory.help.default_warehouse')),
                Toggle::make('is_active')
                    ->label(__('inventory.fields.active'))
                    ->helperText(__('inventory.help.deactivate_warehouse'))
                    ->default(true)
                    // The default warehouse stays active.
                    ->disabled(fn (?Warehouse $record): bool => (bool) $record?->is_default),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')
                    ->label(__('inventory.fields.name'))
                    ->description(fn (Warehouse $record): string => $record->code)
                    ->searchable(['name', 'code'])
                    ->sortable(),
                TextColumn::make('address')
                    ->label(__('inventory.fields.address'))
                    ->limit(40)
                    ->visibleFrom('md'),
                IconColumn::make('is_default')->label(__('inventory.fields.default'))->boolean()->visibleFrom('md'),
                IconColumn::make('is_active')->label(__('inventory.fields.active'))->boolean()->visibleFrom('md'),
            ])
            ->recordActions([
                EditAction::make(),
                // Hidden by the policy for the default warehouse and any with stock history.
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageWarehouses::route('/'),
        ];
    }
}

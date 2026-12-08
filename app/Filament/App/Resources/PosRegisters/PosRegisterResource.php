<?php

namespace App\Filament\App\Resources\PosRegisters;

use App\Filament\App\Resources\PosRegisters\Pages\ManagePosRegisters;
use App\Filament\App\Support\Inventory\WarehouseSelect;
use App\Models\PosRegister;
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
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * The company's tills and the warehouse each sells from.
 */
class PosRegisterResource extends Resource
{
    protected static ?string $model = PosRegister::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedComputerDesktop;

    protected static ?int $navigationSort = 60;

    protected static ?string $recordTitleAttribute = 'name';

    public static function getNavigationGroup(): ?string
    {
        return __('navigation.sales');
    }

    public static function getModelLabel(): string
    {
        return __('pos.register');
    }

    public static function getPluralModelLabel(): string
    {
        return __('pos.registers');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(['default' => 1, 'md' => 2])
            ->components([
                TextInput::make('name')
                    ->label(__('pos.fields.name'))
                    ->required()
                    ->maxLength(80)
                    ->scopedUnique(ignoreRecord: true),
                WarehouseSelect::make('warehouse_id', __('pos.fields.sells_from'))
                    ->helperText(__('pos.help.sells_from')),
                Textarea::make('receipt_footer')
                    ->label(__('pos.fields.receipt_footer'))
                    ->helperText(__('pos.help.receipt_footer'))
                    ->rows(3)
                    ->maxLength(500)
                    ->columnSpanFull(),
                Toggle::make('is_active')
                    ->label(__('pos.fields.active'))
                    ->default(true),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['warehouse', 'openSession.cashier'])->withExists('sessions'))
            ->columns([
                TextColumn::make('name')
                    ->label(__('pos.fields.name'))
                    ->searchable()
                    ->sortable()
                    ->weight('bold'),
                TextColumn::make('warehouse.name')->label(__('pos.fields.sells_from')),
                TextColumn::make('openSession.cashier.name')
                    ->label(__('pos.fields.open_by'))
                    ->placeholder(__('pos.closed'))
                    ->visibleFrom('sm'),
                IconColumn::make('is_active')->label(__('pos.fields.active'))->boolean()->visibleFrom('md'),
            ])
            ->filters([
                TernaryFilter::make('is_active')->label(__('pos.fields.active')),
            ])
            ->recordActions([
                EditAction::make(),
                // Hidden by the policy once the register has been used.
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManagePosRegisters::route('/'),
        ];
    }
}

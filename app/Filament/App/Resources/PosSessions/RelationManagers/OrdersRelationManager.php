<?php

namespace App\Filament\App\Resources\PosSessions\RelationManagers;

use App\Filament\App\Resources\SalesOrders\SalesOrderResource;
use App\Http\Controllers\PosReceiptController;
use App\Models\SalesOrder;
use App\Support\Money\MoneyFormatter;
use Filament\Actions\Action;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * The sales rung up in a session.
 */
class OrdersRelationManager extends RelationManager
{
    protected static string $relationship = 'orders';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('pos.fields.sales');
    }

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('customer'))
            ->defaultSort('id', 'desc')
            ->recordUrl(fn (SalesOrder $record): ?string => SalesOrderResource::canView($record) ? SalesOrderResource::getUrl('view', ['record' => $record]) : null)
            ->columns([
                TextColumn::make('number')
                    ->label(__('sales.fields.number'))
                    ->searchable()
                    ->weight('bold')
                    ->description(fn (SalesOrder $record): string => $record->customer->name ?? __('sales.walk_in')),
                TextColumn::make('created_at')->label(__('pos.fields.date'))->dateTime()->visibleFrom('sm'),
                TextColumn::make('status')->label(__('sales.fields.status'))->badge()->visibleFrom('md'),
                TextColumn::make('total')
                    ->label(__('sales.fields.total'))
                    ->state(fn (SalesOrder $record): string => MoneyFormatter::format($record->total))
                    ->alignEnd(),
            ])
            ->recordActions([
                Action::make('receipt')
                    ->label(__('pos.receipt'))
                    ->icon(Heroicon::OutlinedPrinter)
                    ->iconButton()
                    ->url(fn (SalesOrder $record): string => PosReceiptController::url($record))
                    ->openUrlInNewTab(),
            ]);
    }
}

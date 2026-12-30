<?php

namespace App\Filament\App\Resources\Invoices;

use App\Enums\PaymentStatus;
use App\Filament\App\Resources\Invoices\Pages\ListInvoices;
use App\Filament\App\Resources\SalesOrders\SalesOrderResource;
use App\Filament\App\Support\Tenant;
use App\Http\Controllers\InvoicePdfController;
use App\Models\Invoice;
use App\Support\Money\MoneyFormatter;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Invoices issued for shipped orders, with what is still owed on each.
 * Read-only: an invoice is changed by its order's payments and returns.
 */
class InvoiceResource extends Resource
{
    protected static ?string $model = Invoice::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static ?int $navigationSort = 15;

    protected static ?string $recordTitleAttribute = 'number';

    public static function getNavigationGroup(): ?string
    {
        return __('navigation.sales');
    }

    public static function getModelLabel(): string
    {
        return __('sales.invoice');
    }

    public static function getPluralModelLabel(): string
    {
        return __('sales.invoices');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('salesOrder.customer'))
            ->defaultSort('id', 'desc')
            ->recordUrl(fn (Invoice $record): ?string => SalesOrderResource::canView($record->salesOrder)
                ? SalesOrderResource::getUrl('view', ['record' => $record->salesOrder])
                : null)
            ->columns([
                TextColumn::make('number')
                    ->label(__('sales.fields.number'))
                    ->searchable()
                    ->weight('bold')
                    ->description(fn (Invoice $record): string => $record->salesOrder->number.' · '.($record->salesOrder->customer->name ?? __('sales.walk_in')))->wrap(),
                TextColumn::make('issued_on')->label(__('sales.fields.issued_on'))->date()->sortable()->visibleFrom('md'),
                TextColumn::make('due_on')
                    ->label(__('sales.fields.due_on'))
                    ->date()
                    ->sortable()
                    ->color(fn (Invoice $record): ?string => $record->isOverdue() ? 'danger' : null)->visibleFrom('md'),
                TextColumn::make('total')
                    ->label(__('sales.fields.total'))
                    ->state(fn (Invoice $record): string => MoneyFormatter::format($record->salesOrder->total))
                    ->alignEnd()
                    ->visibleFrom('sm'),
                TextColumn::make('balance')
                    ->label(__('sales.fields.balance'))
                    ->state(fn (Invoice $record): string => MoneyFormatter::format($record->salesOrder->balance()))
                    ->color(fn (Invoice $record): string => $record->salesOrder->balance()->isPositive() ? 'danger' : 'success')
                    ->alignEnd(),
            ])
            ->filters([
                Filter::make('unpaid')
                    ->label(__('sales.filters.unpaid'))
                    ->query(fn (Builder $query) => self::owing($query)),
                Filter::make('overdue')
                    ->label(__('sales.filters.overdue'))
                    ->query(fn (Builder $query) => self::owing($query->where('due_on', '<', Tenant::today()))),
            ])
            ->recordActions([
                Action::make('pdf')
                    ->label(__('sales.actions.invoice_pdf'))
                    ->icon(Heroicon::OutlinedDocumentArrowDown)
                    ->url(fn (Invoice $record): string => InvoicePdfController::url($record))
                    ->openUrlInNewTab(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListInvoices::route('/'),
        ];
    }

    /**
     * Invoices with money still owed: their order's payment status says so.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $invoices
     * @return Builder<TModel>
     */
    private static function owing(Builder $invoices): Builder
    {
        return $invoices->whereHas('salesOrder', fn (Builder $order) => $order->whereIn('payment_status', [PaymentStatus::Unpaid, PaymentStatus::Partial]));
    }
}

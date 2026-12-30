<?php

namespace App\Filament\Admin\Resources\BillingInvoices;

use App\Billing\Models\BillingInvoice;
use App\Enums\BillingInvoiceStatus;
use App\Filament\Admin\Resources\BillingInvoices\Pages\ListBillingInvoices;
use App\Models\Company;
use App\Support\Money\MoneyFormatter;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Every company's billing invoices, read-only.
 */
class BillingInvoiceResource extends Resource
{
    protected static ?string $model = BillingInvoice::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static ?int $navigationSort = 21;

    public static function getModelLabel(): string
    {
        return __('billing.admin.invoice');
    }

    public static function getPluralModelLabel(): string
    {
        return __('billing.admin.invoices');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('company'))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('number')->label(__('billing.fields.number'))->searchable(),
                TextColumn::make('company.name')->label(__('company.company'))->searchable()->visibleFrom('md'),
                TextColumn::make('plan')
                    ->label(__('billing.fields.plan'))
                    ->state(fn (BillingInvoice $record): string => $record->planLabel().' · '.$record->interval->getLabel())
                    ->visibleFrom('md'),
                TextColumn::make('amount')
                    ->label(__('billing.fields.amount'))
                    ->state(fn (BillingInvoice $record): string => MoneyFormatter::format($record->amount))
                    ->alignEnd(),
                TextColumn::make('status')->label(__('billing.fields.status'))->badge(),
                TextColumn::make('gateway')->label(__('billing.fields.gateway'))
                    ->formatStateUsing(fn (string $state): string => Company::gatewayOptions()[$state] ?? $state)
                    ->visibleFrom('lg'),
                TextColumn::make('paid_at')->label(__('billing.fields.paid_at'))->dateTime()->placeholder('—')->sortable()->visibleFrom('md'),
            ])
            ->filters([
                SelectFilter::make('status')->label(__('billing.fields.status'))->options(BillingInvoiceStatus::class),
                SelectFilter::make('gateway')->label(__('billing.fields.gateway'))->options(Company::gatewayOptions()),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListBillingInvoices::route('/'),
        ];
    }
}

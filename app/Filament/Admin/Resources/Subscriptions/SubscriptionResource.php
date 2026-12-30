<?php

namespace App\Filament\Admin\Resources\Subscriptions;

use App\Billing\Models\Subscription;
use App\Billing\Plan;
use App\Enums\BillingInterval;
use App\Enums\SubscriptionStatus;
use App\Filament\Admin\Resources\Subscriptions\Pages\EditSubscription;
use App\Filament\Admin\Resources\Subscriptions\Pages\ListSubscriptions;
use App\Models\Company;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Every company's subscription. Platform staff can correct one by hand (a
 * goodwill extension, a plan given for free); gateway webhooks keep
 * updating subscriptions paid through them.
 */
class SubscriptionResource extends Resource
{
    protected static ?string $model = Subscription::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCreditCard;

    protected static ?int $navigationSort = 20;

    public static function getModelLabel(): string
    {
        return __('billing.admin.subscription');
    }

    public static function getPluralModelLabel(): string
    {
        return __('billing.admin.subscriptions');
    }

    public static function canCreate(): bool
    {
        // Each company gets one when it is created.
        return false;
    }

    /**
     * @return array<string, string>
     */
    public static function planOptions(): array
    {
        return collect(Plan::all())->mapWithKeys(fn (Plan $plan): array => [$plan->key => $plan->label()])->all();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(['default' => 1, 'md' => 2])
            ->components([
                Select::make('plan')->label(__('billing.fields.plan'))->options(self::planOptions())->required()->native(false),
                Select::make('interval')->label(__('billing.fields.interval'))->options(BillingInterval::class)->required()->native(false),
                Select::make('status')->label(__('billing.fields.status'))->options(SubscriptionStatus::class)->required()->native(false),
                DateTimePicker::make('trial_ends_at')->label(__('billing.fields.trial_ends_at')),
                DateTimePicker::make('current_period_end')->label(__('billing.fields.current_period_end')),
                Toggle::make('cancel_at_period_end')->label(__('billing.fields.cancel_at_period_end'))->inline(false),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('company'))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('company.name')->label(__('company.company'))->searchable()->sortable(),
                TextColumn::make('plan')
                    ->label(__('billing.fields.plan'))
                    ->formatStateUsing(fn (string $state): string => Plan::find($state)?->label() ?? $state)
                    ->description(fn (Subscription $record): string => $record->interval->getLabel())->visibleFrom('md'),
                TextColumn::make('status')->label(__('billing.fields.status'))->badge(),
                TextColumn::make('gateway')->label(__('billing.fields.gateway'))
                    ->formatStateUsing(fn (string $state): string => Company::gatewayOptions()[$state] ?? $state)
                    ->visibleFrom('md'),
                TextColumn::make('trial_ends_at')->label(__('billing.fields.trial_ends_at'))->date()->placeholder('—')->sortable()->visibleFrom('lg'),
                TextColumn::make('current_period_end')->label(__('billing.fields.current_period_end'))->date()->placeholder('—')->sortable()->visibleFrom('md'),
            ])
            ->filters([
                SelectFilter::make('status')->label(__('billing.fields.status'))->options(SubscriptionStatus::class),
                SelectFilter::make('plan')->label(__('billing.fields.plan'))->options(self::planOptions()),
                SelectFilter::make('gateway')->label(__('billing.fields.gateway'))->options(Company::gatewayOptions()),
            ])
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSubscriptions::route('/'),
            'edit' => EditSubscription::route('/{record}/edit'),
        ];
    }
}

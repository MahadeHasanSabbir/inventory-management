<?php

namespace App\Filament\App\Pages;

use App\Billing\BillingService;
use App\Billing\Gateways\SslCommerzGateway;
use App\Billing\Gateways\StripeGateway;
use App\Billing\Models\BillingInvoice;
use App\Billing\Models\Subscription;
use App\Billing\Plan;
use App\Billing\PlanLimits;
use App\Enums\BillingInterval;
use App\Filament\App\Support\DomainActionRunner;
use App\Filament\App\Support\Tenant;
use App\Models\Company;
use App\Support\Money\MoneyFormatter;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Exceptions\Halt;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * The company's plan: what it is and allows, choosing or changing it,
 * cancelling, and the invoices (paid here for SSLCommerz). Stays open while
 * the company is read-only, so an overdue bill can be paid.
 */
class ManageBilling extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCreditCard;

    protected static ?int $navigationSort = 95;

    protected static ?string $slug = 'billing';

    protected string $view = 'filament.app.pages.manage-billing';

    public static function canAccess(): bool
    {
        return Tenant::allows('billing.manage');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('navigation.settings');
    }

    public static function getNavigationLabel(): string
    {
        return __('billing.title');
    }

    public function getTitle(): string
    {
        return __('billing.title');
    }

    /**
     * Back from a gateway's checkout: say how it went (the webhook does the work).
     */
    public function mount(): void
    {
        $outcome = request()->query('payment');
        $status = is_string($outcome) ? ['success' => 'success', 'failed' => 'danger', 'cancelled' => 'warning'][$outcome] ?? null : null;

        if ($status !== null) {
            Notification::make()->status($status)->title(__("billing.notifications.payment_{$outcome}"))->send();
        }
    }

    public function subscription(): Subscription
    {
        return Tenant::company()->billing();
    }

    /**
     * Each plan with its prices in the company's billing currency.
     *
     * @return list<array{plan: Plan, month: string|null, year: string|null, current: bool}>
     */
    public function plans(): array
    {
        $subscription = $this->subscription();
        $currency = $subscription->currency();

        return array_map(fn (Plan $plan): array => [
            'plan' => $plan,
            'month' => self::price($plan, $currency, BillingInterval::Month),
            'year' => self::price($plan, $currency, BillingInterval::Year),
            'current' => ! $subscription->onTrial() && $subscription->plan === $plan->key,
        ], Plan::all());
    }

    /**
     * Usage against each limit of the current plan.
     *
     * @return list<array{label: string, used: int, max: int|null}>
     */
    public function usage(): array
    {
        $company = Tenant::company();
        $plan = PlanLimits::plan($company);

        return array_map(fn (string $limit): array => [
            'label' => __('billing.limits.'.$limit),
            'used' => PlanLimits::usage($company, $limit),
            'max' => $plan->limit($limit),
        ], Plan::LIMITS);
    }

    public function choosePlanAction(): Action
    {
        return Action::make('choosePlan')
            ->label(fn (array $arguments): string => __('billing.actions.choose_'.($arguments['interval'] ?? 'month')))
            ->size('sm')
            ->requiresConfirmation()
            ->modalHeading(fn (array $arguments): string => __('billing.choose_heading', [
                'plan' => self::choice($arguments)[0]?->label() ?? '',
            ]))
            ->modalDescription(fn (array $arguments): string => $this->choiceDescription($arguments))
            ->modalIcon(Heroicon::OutlinedCreditCard)
            ->action(function (array $arguments): void {
                [$plan, $interval] = self::choice($arguments);
                $plan ?? throw new Halt;

                $url = DomainActionRunner::run(
                    fn (): ?string => app(BillingService::class)->choosePlan(Tenant::company(), $plan, $interval, Tenant::user()),
                    fn (?string $url): ?string => $url === null ? __('billing.notifications.plan_changed', ['plan' => $plan->label()]) : null,
                );

                if ($url !== null) {
                    $this->redirect($url);
                }
            });
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('portal')
                ->label(__('billing.actions.portal'))
                ->icon(Heroicon::OutlinedCreditCard)
                ->color('gray')
                ->visible(fn (): bool => $this->subscription()->gateway === Company::GATEWAY_STRIPE && $this->subscription()->gateway_customer_id !== null)
                ->action(fn () => $this->redirect(DomainActionRunner::run(fn (): string => app(StripeGateway::class)->portalUrl($this->subscription()), null))),
            Action::make('cancel')
                ->label(__('billing.actions.cancel'))
                ->color('danger')
                ->visible(fn (): bool => $this->subscription()->isPaid() && ! $this->subscription()->cancel_at_period_end)
                ->requiresConfirmation()
                ->modalDescription(fn (): string => __('billing.cancel_confirm', ['date' => (string) $this->subscription()->current_period_end?->toFormattedDateString()]))
                ->action(fn () => DomainActionRunner::run(
                    fn () => app(BillingService::class)->setCancelAtPeriodEnd(Tenant::company(), true),
                    __('billing.notifications.cancelled'),
                )),
            Action::make('resume')
                ->label(__('billing.actions.resume'))
                ->visible(fn (): bool => $this->subscription()->isPaid() && $this->subscription()->cancel_at_period_end)
                ->action(fn () => DomainActionRunner::run(
                    fn () => app(BillingService::class)->setCancelAtPeriodEnd(Tenant::company(), false),
                    __('billing.notifications.resumed'),
                )),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading(__('billing.invoices'))
            ->query(fn (): Builder => BillingInvoice::query()->where('company_id', Tenant::company()->id))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('number')
                    ->label(__('billing.fields.number'))
                    ->description(fn (BillingInvoice $record): string => $record->planLabel().' · '.$record->interval->getLabel()),
                TextColumn::make('period_start')
                    ->label(__('billing.fields.period'))
                    ->state(fn (BillingInvoice $record): ?string => $record->period_start === null
                        ? null
                        : $record->period_start->toFormattedDateString().' – '.$record->period_end?->toFormattedDateString())
                    ->placeholder(__('billing.fields.not_paid'))
                    ->visibleFrom('md'),
                TextColumn::make('amount')
                    ->label(__('billing.fields.amount'))
                    ->state(fn (BillingInvoice $record): string => MoneyFormatter::format($record->amount))
                    ->alignEnd(),
                TextColumn::make('status')
                    ->label(__('billing.fields.status'))
                    ->badge(),
                TextColumn::make('paid_at')
                    ->label(__('billing.fields.paid_at'))
                    ->date()
                    ->placeholder('—')
                    ->description(fn (BillingInvoice $record): ?string => $record->isOpen() ? __('billing.fields.due', ['date' => (string) $record->due_on?->toFormattedDateString()]) : null)
                    ->visibleFrom('sm'),
            ])
            ->recordActions([
                Action::make('pay')
                    ->label(__('billing.actions.pay'))
                    ->icon(Heroicon::OutlinedCreditCard)
                    ->visible(fn (BillingInvoice $record): bool => $record->isOpen() && $record->gateway === Company::GATEWAY_SSLCOMMERZ)
                    ->action(fn (BillingInvoice $record) => $this->redirect(DomainActionRunner::run(fn (): string => app(SslCommerzGateway::class)->pay($record, Tenant::user()), null))),
            ])
            ->paginated([10])
            ->emptyStateHeading(__('billing.no_invoices'));
    }

    /**
     * What choosing a plan will do, for the confirmation.
     *
     * @param  array<string, mixed>  $arguments
     */
    private function choiceDescription(array $arguments): string
    {
        [$plan, $interval] = self::choice($arguments);
        $subscription = $this->subscription();
        $price = $plan === null ? null : self::price($plan, $subscription->currency(), $interval);

        return match (true) {
            $price === null => '',
            ! $subscription->changesInPlace() => __('billing.choose.checkout', ['price' => $price]),
            $subscription->isRecurringAtGateway() => __('billing.choose.prorated', ['price' => $price]),
            default => __('billing.choose.next_renewal', [
                'price' => $price,
                'date' => (string) $subscription->current_period_end?->toFormattedDateString(),
            ]),
        };
    }

    /**
     * The plan and interval a choosePlan call is for.
     *
     * @param  array<string, mixed>  $arguments
     * @return array{0: Plan|null, 1: BillingInterval}
     */
    private static function choice(array $arguments): array
    {
        return [
            Plan::find((string) ($arguments['plan'] ?? '')),
            BillingInterval::tryFrom((string) ($arguments['interval'] ?? '')) ?? BillingInterval::Month,
        ];
    }

    private static function price(Plan $plan, string $currency, BillingInterval $interval): ?string
    {
        $price = $plan->price($currency, $interval);

        return $price === null ? null : MoneyFormatter::format($price);
    }
}

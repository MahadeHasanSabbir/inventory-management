{{--
    The company's plan (App\Filament\App\Pages\ManageBilling): status, usage,
    the plans to choose from and the invoices. Plain CSS, like the till: the
    panel's stylesheet only carries the utility classes Filament itself uses.
--}}
@php
    $subscription = $this->subscription();
    $current = $subscription->currentPlan();
@endphp

<x-filament-panels::page>
    <style>
        .bill-grid { display: grid; gap: 1rem; grid-template-columns: repeat(auto-fit, minmax(15rem, 1fr)); }
        .bill-stack { display: flex; flex-direction: column; gap: .5rem; }
        .bill-row { display: flex; justify-content: space-between; gap: .75rem; font-size: .875rem; }
        .bill-muted { color: var(--gray-500); font-size: .875rem; }
        .bill-price { font-size: 1.25rem; font-weight: 700; }
        .bill-name { font-size: 1.125rem; font-weight: 600; display: flex; align-items: center; gap: .5rem; }
        .bill-list { margin: 0; padding-inline-start: 1.1rem; font-size: .875rem; list-style: disc; }
        .bill-actions { display: flex; flex-wrap: wrap; gap: .5rem; margin-top: auto; padding-top: .5rem; }
        .bill-over { color: var(--danger-600); font-weight: 600; }
        .bill-card { height: 100%; }
    </style>

    <x-filament::section :heading="__('billing.current')">
        <div class="bill-stack">
            <div class="bill-name">
                {{ $current->label() }}
                <x-filament::badge :color="$subscription->status->getColor()">{{ $subscription->status->getLabel() }}</x-filament::badge>
            </div>
            <div class="bill-muted">
                @if ($subscription->onTrial())
                    {{ __('billing.state.trial', ['date' => $subscription->trial_ends_at?->toFormattedDateString()]) }}
                @elseif ($subscription->isPaid())
                    {{ __($subscription->cancel_at_period_end ? 'billing.state.ends' : 'billing.state.renews', [
                        'date' => $subscription->current_period_end?->toFormattedDateString(),
                        'interval' => $subscription->interval->getLabel(),
                    ]) }}
                    @if ($subscription->next_plan)
                        · {{ __('billing.state.next_plan', ['plan' => \App\Billing\Plan::find($subscription->next_plan)?->label()]) }}
                    @endif
                @elseif ($subscription->inGrace())
                    <span class="bill-over">{{ __('billing.state.grace', ['date' => $subscription->graceEndsAt()?->toFormattedDateString()]) }}</span>
                @else
                    <span class="bill-over">{{ __('billing.state.locked') }}</span>
                @endif
            </div>
            <div class="bill-muted">{{ __('billing.gateway', ['gateway' => \App\Models\Company::gatewayOptions()[$subscription->gateway] ?? $subscription->gateway, 'currency' => $subscription->currency()]) }}</div>
        </div>
    </x-filament::section>

    <x-filament::section :heading="__('billing.usage')">
        <div class="bill-grid">
            @foreach ($this->usage() as $usage)
                <div class="bill-row">
                    <span>{{ $usage['label'] }}</span>
                    <span @class(['bill-over' => $usage['max'] !== null && $usage['used'] >= $usage['max']])>
                        {{ $usage['used'] }} / {{ $usage['max'] ?? __('billing.unlimited') }}
                    </span>
                </div>
            @endforeach
        </div>
    </x-filament::section>

    <div class="bill-grid">
        @foreach ($this->plans() as $option)
            @php($plan = $option['plan'])
            <x-filament::section class="bill-card">
                <div class="bill-stack" style="height: 100%">
                    <div class="bill-name">
                        {{ $plan->label() }}
                        @if ($option['current'])
                            <x-filament::badge color="success">{{ __('billing.current_badge') }}</x-filament::badge>
                        @endif
                    </div>
                    <div>
                        <span class="bill-price">{{ $option['month'] ?? '—' }}</span>
                        <span class="bill-muted">/ {{ __('billing.intervals.month') }}</span>
                    </div>
                    @if ($option['year'])
                        <div class="bill-muted">{{ __('billing.yearly_price', ['price' => $option['year']]) }}</div>
                    @endif
                    <ul class="bill-list">
                        @foreach (\App\Billing\Plan::LIMITS as $limit)
                            <li>{{ __('billing.limits.'.$limit) }}: {{ $plan->limit($limit) ?? __('billing.unlimited') }}</li>
                        @endforeach
                        @foreach ($plan->features() as $feature)
                            <li>{{ __('billing.features.'.$feature) }}</li>
                        @endforeach
                    </ul>
                    <div class="bill-actions">
                        @if ($option['month'])
                            {{ ($this->choosePlanAction)(['plan' => $plan->key, 'interval' => 'month']) }}
                        @endif
                        @if ($option['year'])
                            {{ ($this->choosePlanAction)(['plan' => $plan->key, 'interval' => 'year']) }}
                        @endif
                    </div>
                </div>
            </x-filament::section>
        @endforeach
    </div>

    {{ $this->table }}
</x-filament-panels::page>

<x-site-layout :title="__('site.nav.pricing')">
    <section class="mx-auto max-w-6xl px-4 py-12 sm:px-6 sm:py-16">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <h1 class="text-3xl font-semibold text-slate-900">{{ __('site.pricing.title') }}</h1>
                <p class="mt-2 text-slate-600">{{ __('site.pricing.lead', ['days' => $trialDays]) }}</p>
            </div>

            <div class="inline-flex rounded-lg border border-slate-300 p-1 text-sm" role="group" aria-label="{{ __('site.pricing.currency') }}">
                @foreach ($currencies as $code)
                    <a href="{{ route('site.pricing', ['currency' => $code]) }}"
                       @class(['inline-flex min-h-10 items-center rounded-md px-4', 'bg-indigo-600 text-white' => $code === $currency, 'hover:text-indigo-700' => $code !== $currency])
                       @if ($code === $currency) aria-current="true" @endif>{{ $code }}</a>
                @endforeach
            </div>
        </div>

        <div class="mt-10 grid gap-6 md:grid-cols-3">
            @foreach ($plans as $plan)
                <div class="flex flex-col rounded-2xl border border-slate-200 p-6">
                    <h2 class="text-xl font-semibold text-slate-900">{{ $plan['label'] }}</h2>
                    <p class="mt-4"><span class="text-3xl font-semibold text-slate-900">{{ $plan['monthly'] }}</span> <span class="text-slate-500">{{ __('site.pricing.per_month') }}</span></p>
                    <p class="text-sm text-slate-500">{{ __('billing.yearly_price', ['price' => $plan['yearly']]) }}</p>

                    <ul class="mt-6 space-y-2 text-sm">
                        @foreach ($plan['limits'] as $limit => $max)
                            <li class="flex justify-between gap-4 border-b border-slate-100 pb-2">
                                <span class="text-slate-600">{{ __("billing.limits.{$limit}") }}</span>
                                <span class="font-medium">{{ $max === null ? __('billing.unlimited') : \Illuminate\Support\Number::format($max, locale: \App\Support\Money\MoneyFormatter::intlLocale(app()->getLocale())) }}</span>
                            </li>
                        @endforeach
                    </ul>

                    <ul class="mt-4 flex-1 space-y-2 text-sm">
                        @foreach ($plan['features'] as $feature)
                            <li class="flex gap-2"><span aria-hidden="true" class="text-indigo-600">✓</span>{{ __("billing.features.{$feature}") }}</li>
                        @endforeach
                    </ul>

                    <a href="{{ route('filament.app.auth.register') }}" class="mt-6 inline-flex min-h-11 items-center justify-center rounded-lg bg-indigo-600 px-4 font-medium text-white hover:bg-indigo-700">{{ __('site.nav.start_trial') }}</a>
                </div>
            @endforeach
        </div>

        <p class="mt-8 text-sm text-slate-500">{{ __('site.pricing.footnote') }}</p>
    </section>
</x-site-layout>

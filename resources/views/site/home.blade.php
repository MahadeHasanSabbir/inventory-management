<x-site-layout>
    <section class="bg-gradient-to-b from-indigo-50 to-white">
        <div class="mx-auto max-w-6xl px-4 py-16 sm:px-6 sm:py-24">
            <h1 class="max-w-3xl text-3xl font-semibold tracking-tight text-slate-900 sm:text-5xl">{{ __('site.home.headline') }}</h1>
            <p class="mt-5 max-w-2xl text-lg text-slate-600">{{ __('site.home.lead') }}</p>
            <div class="mt-8 flex flex-col gap-3 sm:flex-row">
                <a href="{{ route('filament.app.auth.register') }}" class="inline-flex min-h-12 items-center justify-center rounded-lg bg-indigo-600 px-6 font-medium text-white hover:bg-indigo-700">{{ __('site.home.cta', ['days' => config('plans.trial_days')]) }}</a>
                <a href="{{ route('site.pricing') }}" class="inline-flex min-h-12 items-center justify-center rounded-lg border border-slate-300 px-6 font-medium hover:border-indigo-400">{{ __('site.home.see_pricing') }}</a>
            </div>
        </div>
    </section>

    <section class="mx-auto max-w-6xl px-4 py-16 sm:px-6">
        <h2 class="text-2xl font-semibold text-slate-900">{{ __('site.home.features_title') }}</h2>
        <div class="mt-8 grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
            @foreach (['inventory', 'batches', 'pos', 'purchasing', 'forecasting', 'api'] as $feature)
                <div class="rounded-xl border border-slate-200 p-6">
                    <h3 class="font-semibold text-slate-900">{{ __("site.home.features.{$feature}.title") }}</h3>
                    <p class="mt-2 text-sm text-slate-600">{{ __("site.home.features.{$feature}.body") }}</p>
                </div>
            @endforeach
        </div>
    </section>

    <section class="bg-slate-50">
        <div class="mx-auto max-w-6xl px-4 py-16 sm:px-6">
            <h2 class="text-2xl font-semibold text-slate-900">{{ __('site.home.trust_title') }}</h2>
            <ul class="mt-6 grid gap-4 text-slate-700 sm:grid-cols-2">
                @foreach (['languages', 'security', 'currencies', 'mobile'] as $point)
                    <li class="flex gap-3"><span aria-hidden="true" class="text-indigo-600">✓</span><span>{{ __("site.home.trust.{$point}") }}</span></li>
                @endforeach
            </ul>
        </div>
    </section>
</x-site-layout>

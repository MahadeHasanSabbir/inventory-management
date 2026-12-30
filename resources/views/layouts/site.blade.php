<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="scroll-smooth">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="description" content="{{ __('site.meta_description') }}">

        <title>{{ isset($title) ? $title.' · ' : '' }}{{ config('app.name') }}</title>

        @fonts
        @vite('resources/css/site.css')
    </head>
    <body class="min-h-screen bg-white text-slate-800 antialiased">
        <header class="border-b border-slate-200">
            <nav class="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-3 px-4 py-4 sm:px-6">
                <a href="{{ route('site.home') }}" class="text-lg font-semibold text-indigo-700">{{ config('app.name') }}</a>

                <div class="flex flex-wrap items-center gap-x-5 gap-y-2 text-sm">
                    <a href="{{ route('site.pricing') }}" @class(['hover:text-indigo-700', 'font-semibold text-indigo-700' => request()->routeIs('site.pricing')])>{{ __('site.nav.pricing') }}</a>
                    <a href="{{ route('site.contact') }}" @class(['hover:text-indigo-700', 'font-semibold text-indigo-700' => request()->routeIs('site.contact')])>{{ __('site.nav.contact') }}</a>

                    @foreach (\App\Support\Localization\Locales::options() as $code => $name)
                        @continue($code === app()->getLocale())
                        <form method="POST" action="{{ route('locale.switch', $code) }}">
                            @csrf
                            <button type="submit" lang="{{ $code }}" class="min-h-11 rounded px-2 text-slate-600 hover:text-indigo-700">{{ $name }}</button>
                        </form>
                    @endforeach

                    <a href="{{ route('filament.app.auth.login') }}" class="hover:text-indigo-700">{{ __('site.nav.sign_in') }}</a>
                    <a href="{{ route('filament.app.auth.register') }}" class="inline-flex min-h-11 items-center rounded-lg bg-indigo-600 px-4 font-medium text-white hover:bg-indigo-700">{{ __('site.nav.start_trial') }}</a>
                </div>
            </nav>
        </header>

        <main>
            {{ $slot }}
        </main>

        <footer class="border-t border-slate-200">
            <div class="mx-auto flex max-w-6xl flex-col gap-2 px-4 py-8 text-sm text-slate-500 sm:flex-row sm:justify-between sm:px-6">
                <p>© {{ now()->year }} {{ config('app.name') }}</p>
                <p class="flex gap-4">
                    <a href="{{ route('site.pricing') }}" class="hover:text-indigo-700">{{ __('site.nav.pricing') }}</a>
                    <a href="{{ route('site.contact') }}" class="hover:text-indigo-700">{{ __('site.nav.contact') }}</a>
                    <a href="{{ url('/docs/api') }}" class="hover:text-indigo-700">{{ __('site.nav.api_docs') }}</a>
                </p>
            </div>
        </footer>
    </body>
</html>

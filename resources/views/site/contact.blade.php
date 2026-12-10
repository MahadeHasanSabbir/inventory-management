<x-site-layout :title="__('site.nav.contact')">
    <section class="mx-auto max-w-2xl px-4 py-12 sm:px-6 sm:py-16">
        <h1 class="text-3xl font-semibold text-slate-900">{{ __('site.contact.title') }}</h1>
        <p class="mt-2 text-slate-600">{{ __('site.contact.lead') }}</p>

        @if (session('status'))
            <div class="mt-6 rounded-lg border border-green-200 bg-green-50 p-4 text-green-800" role="status">{{ session('status') }}</div>
        @endif

        <form method="POST" action="{{ route('site.contact.store') }}" class="mt-8 space-y-5">
            @csrf

            @foreach ([['name', 'text', true, 'name'], ['email', 'email', true, 'email'], ['company_name', 'text', false, 'organization'], ['phone', 'tel', false, 'tel']] as [$field, $type, $required, $autocomplete])
                <div>
                    <label for="{{ $field }}" class="block text-sm font-medium">{{ __('site.contact.fields.'.$field) }}@if ($required) <span class="text-red-600">*</span>@endif</label>
                    <input id="{{ $field }}" name="{{ $field }}" type="{{ $type }}" value="{{ old($field) }}" autocomplete="{{ $autocomplete }}" @required($required)
                           class="mt-1 block min-h-11 w-full rounded-lg border border-slate-300 px-3 focus:border-indigo-500 focus:ring-indigo-500">
                    @error($field)<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                </div>
            @endforeach

            <div>
                <label for="message" class="block text-sm font-medium">{{ __('site.contact.fields.message') }} <span class="text-red-600">*</span></label>
                <textarea id="message" name="message" rows="5" required class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 focus:border-indigo-500 focus:ring-indigo-500">{{ old('message') }}</textarea>
                @error('message')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
            </div>

            {{-- Honeypot: hidden from people; bots that fill it in are refused. --}}
            <div class="hidden" aria-hidden="true">
                <label for="website">Website</label>
                <input id="website" name="website" type="text" tabindex="-1" autocomplete="off">
            </div>

            <button type="submit" class="inline-flex min-h-12 w-full items-center justify-center rounded-lg bg-indigo-600 px-6 font-medium text-white hover:bg-indigo-700 sm:w-auto">{{ __('site.contact.send') }}</button>
        </form>
    </section>
</x-site-layout>

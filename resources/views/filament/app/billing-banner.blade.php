{{-- See App\Filament\App\Support\BillingBanner. --}}
<div role="status" style="margin-bottom: 1rem; padding: .75rem 1rem; border-radius: .75rem; display: flex; flex-wrap: wrap; gap: .5rem 1rem; align-items: center; justify-content: space-between;
    background: var(--{{ $color }}-50); color: var(--{{ $color }}-700); border: 1px solid var(--{{ $color }}-200);">
    <span>{{ $message }}</span>
    @if ($url)
        <x-filament::link :href="$url" :color="$color" weight="semibold">{{ __('billing.banner.action') }}</x-filament::link>
    @endif
</div>

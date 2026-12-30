{{--
    The till (App\Filament\App\Pages\PointOfSale). Phones switch between the
    item list and the cart with tabs; from 768px they sit side by side.
    Styles are plain CSS below: the panel's stylesheet only carries the
    utility classes Filament itself uses.
--}}
@use('App\Support\Inventory\Quantity')
@use('App\Support\Money\MoneyFormatter')

<x-filament-panels::page>
    <style>
        .pos { display: grid; gap: 1rem; }
        .pos-tabs { justify-content: center; }
        .pos-hidden { display: none; }
        .pos-stack { display: flex; flex-direction: column; gap: .75rem; }
        .pos-row { display: flex; align-items: center; gap: .5rem; }
        .pos-grow { flex: 1 1 auto; min-width: 0; }
        .pos-products { display: grid; grid-template-columns: repeat(auto-fill, minmax(8.5rem, 1fr)); gap: .5rem; }
        .pos-product { display: flex; flex-direction: column; gap: .25rem; text-align: start; padding: .75rem; min-height: 5.5rem;
            border-radius: .75rem; border: 1px solid var(--gray-200); background: var(--color-white, #fff); cursor: pointer; }
        .pos-product:hover, .pos-product:focus-visible { border-color: var(--primary-500); }
        .dark .pos-product { border-color: rgb(255 255 255 / .1); background: rgb(255 255 255 / .05); }
        .pos-name { font-weight: 600; font-size: .875rem; line-height: 1.25rem; overflow-wrap: anywhere; }
        .pos-muted { color: var(--gray-500); font-size: .75rem; }
        .pos-price { font-weight: 600; margin-top: auto; }
        .pos-out { color: var(--danger-600); }
        .pos-line { padding: .75rem 0; border-bottom: 1px solid var(--gray-200); }
        .dark .pos-line { border-color: rgb(255 255 255 / .1); }
        .pos-qty { width: 4.5rem; text-align: center; }
        .pos-discount { width: 4rem; text-align: end; }
        .pos-num { text-align: end; white-space: nowrap; font-variant-numeric: tabular-nums; }
        .pos-total { font-size: 1.5rem; font-weight: 700; }
        .pos-chip { display: inline-flex; align-items: center; gap: .25rem; font-size: .75rem; padding: .125rem .5rem; border-radius: 9999px; background: var(--gray-100); margin: .125rem; }
        .dark .pos-chip { background: rgb(255 255 255 / .1); }
        .pos-chip button { color: var(--gray-500); }
        .pos-video { width: 100%; max-height: 50vh; border-radius: .75rem; background: #000; object-fit: cover; }
        .pos-charge { width: 100%; justify-content: center; min-height: 3.5rem; }
        .pos-cart { position: sticky; top: 4.5rem; }
        @media (min-width: 768px) {
            .pos { grid-template-columns: minmax(0, 3fr) minmax(0, 2fr); align-items: start; }
            .pos-tabs { display: none; }
            .pos-hidden { display: block; }
        }
    </style>

    @php
        $session = $this->session;
        $lines = $this->lines();
        $totals = $this->totals();
        $lastSale = $this->lastSale;
    @endphp

    @if ($session === null)
        <x-filament::section>
            <x-filament::empty-state
                icon="heroicon-o-lock-closed"
                :heading="__('pos.help.no_session_heading')"
                :description="__('pos.help.no_session')"
            >
                <x-slot name="footer">
                    {{ $this->openSessionAction }}
                </x-slot>
            </x-filament::empty-state>
        </x-filament::section>
    @else
        <div
            x-data="{
                tab: 'products',
                camera: false,
                cameraError: null,
                async startCamera() {
                    if (! window.posScanner) {
                        this.cameraError = @js(__('pos.errors.camera_unavailable'));
                        return;
                    }
                    this.cameraError = null;
                    this.camera = true;
                    await this.$nextTick();
                    try {
                        await window.posScanner.start(this.$refs.video, (code) => $wire.scan(code));
                    } catch (error) {
                        this.camera = false;
                        this.cameraError = @js(__('pos.errors.camera_unavailable'));
                    }
                },
                stopCamera() {
                    window.posScanner?.stop();
                    this.camera = false;
                },
                refocus() {
                    // Keep the scan box ready for a USB scanner; on touch screens that would pop up the keyboard.
                    if (window.matchMedia('(pointer: fine)').matches) {
                        this.$refs.code?.focus();
                    }
                },
            }"
            x-on:pos-scanned.window="window.posScanner?.feedback(true); refocus()"
            x-on:pos-scan-failed.window="window.posScanner?.feedback(false); refocus()"
            x-on:beforeunload.window="stopCamera()"
            class="pos-stack"
        >
            {{-- Scan box --}}
            <form wire:submit="scan" class="pos-row">
                <x-filament::input.wrapper prefix-icon="heroicon-o-qr-code" class="pos-grow">
                    <x-filament::input
                        type="text"
                        wire:model="code"
                        x-ref="code"
                        autofocus
                        autocomplete="off"
                        enterkeyhint="done"
                        maxlength="128"
                        :placeholder="__('pos.fields.scan')"
                    />
                </x-filament::input.wrapper>
                <x-filament::button type="submit" color="gray" icon="heroicon-o-plus">
                    {{ __('pos.actions.add') }}
                </x-filament::button>
                <x-filament::icon-button
                    icon="heroicon-o-camera"
                    color="gray"
                    size="lg"
                    :label="__('pos.actions.camera')"
                    x-on:click="camera ? stopCamera() : startCamera()"
                />
            </form>

            <template x-if="cameraError">
                <p class="pos-out" x-text="cameraError"></p>
            </template>

            <div x-show="camera" x-cloak class="pos-stack">
                <video x-ref="video" class="pos-video" playsinline muted></video>
                <x-filament::button color="gray" x-on:click="stopCamera()">
                    {{ __('pos.actions.stop_camera') }}
                </x-filament::button>
            </div>

            {{-- Phone tabs --}}
            <x-filament::tabs contained class="pos-tabs">
                <x-filament::tabs.item alpine-active="tab === 'products'" x-on:click="tab = 'products'" icon="heroicon-o-squares-2x2">
                    {{ __('pos.items') }}
                </x-filament::tabs.item>
                <x-filament::tabs.item alpine-active="tab === 'cart'" x-on:click="tab = 'cart'" icon="heroicon-o-shopping-cart" :badge="count($lines) ?: null">
                    {{ __('pos.cart') }}
                </x-filament::tabs.item>
            </x-filament::tabs>

            <div class="pos">
                {{-- Items --}}
                <div :class="{ 'pos-hidden': tab !== 'products' }" class="pos-stack">
                    <x-filament::input.wrapper prefix-icon="heroicon-o-magnifying-glass">
                        <x-filament::input
                            type="search"
                            wire:model.live.debounce.400ms="search"
                            :placeholder="__('pos.fields.search')"
                        />
                    </x-filament::input.wrapper>

                    <div class="pos-products">
                        @forelse ($this->products as $variant)
                            <button
                                type="button"
                                class="pos-product"
                                wire:key="product-{{ $variant->id }}"
                                wire:click="add({{ $variant->id }})"
                            >
                                <span class="pos-name">{{ $variant->displayName() }}</span>
                                <span class="pos-muted">{{ $variant->sku }}</span>
                                <span class="pos-price">{{ MoneyFormatter::format($variant->price) }}</span>
                                @if ($variant->product->track_stock)
                                    @php($available = $variant->getAttribute('available_here') ?? 0)
                                    <span @class(['pos-muted', 'pos-out' => (float) $available <= 0])>
                                        {{ __('pos.available', ['quantity' => Quantity::format($available)]) }}
                                    </span>
                                @endif
                            </button>
                        @empty
                            <p class="pos-muted">{{ __('pos.help.no_items') }}</p>
                        @endforelse
                    </div>
                </div>

                {{-- Cart --}}
                <div :class="{ 'pos-hidden': tab !== 'cart' }" class="pos-cart">
                    <x-filament::section>
                        @if ($lastSale)
                            <div class="pos-stack" style="margin-bottom: 1rem;">
                                <x-filament::callout
                                    icon="heroicon-o-check-circle"
                                    color="success"
                                    :heading="__('pos.sale_complete', ['number' => $lastSale['number']])"
                                    :description="$lastSale['change'] === null ? null : __('pos.help.change', ['amount' => $lastSale['change']])"
                                />
                                <div class="pos-row">
                                    <x-filament::button
                                        tag="a"
                                        :href="$lastSale['receipt']"
                                        target="_blank"
                                        icon="heroicon-o-printer"
                                        class="pos-grow"
                                    >
                                        {{ __('pos.actions.print_receipt') }}
                                    </x-filament::button>
                                    <x-filament::button color="gray" wire:click="newSale" class="pos-grow">
                                        {{ __('pos.actions.new_sale') }}
                                    </x-filament::button>
                                </div>
                            </div>
                        @endif

                        <div class="pos-row" style="justify-content: space-between;">
                            {{ $this->customerAction }}
                            @if ($lines !== [])
                                <x-filament::link color="danger" tag="button" wire:click="clearCart" wire:confirm="{{ __('pos.confirm.clear') }}">
                                    {{ __('pos.actions.clear') }}
                                </x-filament::link>
                            @endif
                        </div>

                        <div>
                            @forelse ($lines as $line)
                                <div class="pos-line" wire:key="line-{{ $line['key'] }}">
                                    <div class="pos-row" style="align-items: flex-start;">
                                        <div class="pos-grow">
                                            <div class="pos-name">{{ $line['name'] }}</div>
                                            <div class="pos-muted">{{ $line['sku'] }} · {{ $line['price'] }}</div>
                                        </div>
                                        <div class="pos-num pos-name">{{ $line['total'] }}</div>
                                        <x-filament::icon-button
                                            icon="heroicon-o-trash"
                                            color="gray"
                                            size="sm"
                                            :label="__('pos.actions.remove')"
                                            wire:click="remove('{{ $line['key'] }}')"
                                        />
                                    </div>

                                    @if ($line['serial'])
                                        <div>
                                            @foreach ($line['serials'] as $serial)
                                                <span class="pos-chip" wire:key="serial-{{ $line['key'] }}-{{ $serial }}">
                                                    {{ $serial }}
                                                    <button type="button" aria-label="{{ __('pos.actions.remove') }}" wire:click="removeSerial('{{ $line['key'] }}', @js($serial))">×</button>
                                                </span>
                                            @endforeach
                                        </div>
                                    @endif

                                    <div class="pos-row" style="margin-top: .5rem;">
                                        @unless ($line['serial'])
                                            <x-filament::icon-button icon="heroicon-o-minus" color="gray" size="lg" :label="__('pos.actions.less')" wire:click="decrement('{{ $line['key'] }}')" />
                                            <x-filament::input.wrapper>
                                                <x-filament::input
                                                    type="text"
                                                    inputmode="decimal"
                                                    class="pos-qty"
                                                    wire:model.blur="cart.{{ $line['key'] }}.quantity"
                                                    :aria-label="__('sales.fields.quantity')"
                                                />
                                            </x-filament::input.wrapper>
                                            <x-filament::icon-button icon="heroicon-o-plus" color="gray" size="lg" :label="__('pos.actions.more')" wire:click="increment('{{ $line['key'] }}')" />
                                        @else
                                            <span class="pos-muted">{{ __('sales.fields.quantity') }}: {{ $line['quantity'] }}</span>
                                        @endunless
                                        <span class="pos-grow"></span>
                                        <x-filament::input.wrapper suffix="%">
                                            <x-filament::input
                                                type="text"
                                                inputmode="decimal"
                                                class="pos-discount"
                                                wire:model.blur="cart.{{ $line['key'] }}.discount_rate"
                                                :aria-label="__('sales.fields.discount')"
                                                :title="__('sales.fields.discount')"
                                            />
                                        </x-filament::input.wrapper>
                                    </div>
                                </div>
                            @empty
                                <p class="pos-muted" style="padding: 1.5rem 0; text-align: center;">{{ __('pos.help.empty_cart') }}</p>
                            @endforelse
                        </div>

                        <table style="width: 100%; margin: 1rem 0;">
                            <tr>
                                <td class="pos-muted">{{ __('sales.fields.subtotal') }}</td>
                                <td class="pos-num">{{ MoneyFormatter::format($totals['subtotal']) }}</td>
                            </tr>
                            @unless ($totals['discount']->isZero())
                                <tr>
                                    <td class="pos-muted">{{ __('sales.fields.discount_total') }}</td>
                                    <td class="pos-num">−{{ MoneyFormatter::format($totals['discount']) }}</td>
                                </tr>
                            @endunless
                            @unless ($totals['tax']->isZero())
                                <tr>
                                    <td class="pos-muted">{{ __('sales.fields.tax') }}</td>
                                    <td class="pos-num">{{ MoneyFormatter::format($totals['tax']) }}</td>
                                </tr>
                            @endunless
                            <tr>
                                <td class="pos-total">{{ __('sales.fields.total') }}</td>
                                <td class="pos-num pos-total">{{ MoneyFormatter::format($totals['total']) }}</td>
                            </tr>
                        </table>

                        {{ $this->checkoutAction }}
                    </x-filament::section>
                </div>
            </div>
        </div>
    @endif
</x-filament-panels::page>

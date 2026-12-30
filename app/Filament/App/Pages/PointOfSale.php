<?php

namespace App\Filament\App\Pages;

use App\Actions\Pos\CompletePosSale;
use App\Actions\Pos\OpenPosSession;
use App\Enums\PaymentMethod;
use App\Enums\SerialStatus;
use App\Enums\TrackingMode;
use App\Filament\App\Resources\PosSessions\PosSessionResource;
use App\Filament\App\Support\CustomerSelect;
use App\Filament\App\Support\DomainActionRunner;
use App\Filament\App\Support\Forms\MoneyInput;
use App\Filament\App\Support\Tenant;
use App\Http\Controllers\PosReceiptController;
use App\Models\Customer;
use App\Models\PosRegister;
use App\Models\PosSession;
use App\Models\ProductVariant;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Support\Decimal;
use App\Support\Inventory\Quantity;
use App\Support\Inventory\ScannedCode;
use App\Support\Money\EnteredAmount;
use App\Support\Money\MoneyFormatter;
use App\Support\Percent;
use App\Support\Tenancy\CurrentCompany;
use BackedEnum;
use Brick\Math\BigDecimal;
use Brick\Money\Money;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Vite;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;

/**
 * The till, built for a phone or tablet: scan (USB scanner, keyboard or the
 * camera) or tap items into the cart, take payment, print the receipt.
 *
 * Only item ids, quantities, discounts and serials live in the browser;
 * names, prices and totals are worked out on the server (as the order will
 * price them) on every render, and CompletePosSale prices the sale again.
 *
 * @property-read PosSession|null $session
 * @property-read Collection<int, ProductVariant> $products
 */
class PointOfSale extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShoppingCart;

    protected static ?int $navigationSort = 5;

    protected static ?string $slug = 'pos';

    protected string $view = 'filament.app.pages.point-of-sale';

    protected Width|string|null $maxContentWidth = Width::Full;

    /**
     * Lines by key: variant id, quantity, discount %, and serials for serial items.
     * Kept valid by updatedCart() whatever the browser sends.
     *
     * @var array<string, array{variant_id: int, quantity: string, discount_rate: string, serials: list<string>}>
     */
    public array $cart = [];

    #[Locked]
    public ?int $customerId = null;

    #[Locked]
    public ?string $customerName = null;

    /** The scan box. */
    public string $code = '';

    /** The item search box. */
    public string $search = '';

    /** Sent with the sale so that submitting it twice rings it up once; new for every cart. */
    public string $cartKey = '';

    /**
     * The sale just completed: number, change to give (formatted) and receipt link.
     *
     * @var array{number: string, change: string|null, receipt: string}|null
     */
    public ?array $lastSale = null;

    /**
     * The priced cart for this request, by the cart it was priced from.
     *
     * @var array{0: string, 1: array{lines: list<array<string, mixed>>, totals: array{subtotal: Money, discount: Money, tax: Money, total: Money}}}|null
     */
    private ?array $priced = null;

    public static function canAccess(): bool
    {
        $company = app(CurrentCompany::class)->get();

        return $company !== null && auth()->user()?->hasCompanyPermission($company, 'pos.sell') === true;
    }

    public static function getNavigationGroup(): ?string
    {
        return __('navigation.sales');
    }

    public static function getNavigationLabel(): string
    {
        return __('pos.title');
    }

    public function getTitle(): string|Htmlable
    {
        $session = $this->session;

        return $session === null ? __('pos.title') : __('pos.title').' · '.$session->register->name;
    }

    public function mount(): void
    {
        $this->cartKey = (string) Str::uuid();
    }

    /**
     * The signed-in cashier's open session, looked up on every request.
     */
    #[Computed]
    public function session(): ?PosSession
    {
        return PosSession::query()->open()
            ->where('opened_by', Tenant::user()->id)
            ->with('register')
            ->first();
    }

    /**
     * The cart as shown: names, prices and amounts from the catalog.
     *
     * @return list<array<string, mixed>>
     */
    public function lines(): array
    {
        return $this->pricedCart()['lines'];
    }

    /**
     * @return array{subtotal: Money, discount: Money, tax: Money, total: Money}
     */
    public function totals(): array
    {
        return $this->pricedCart()['totals'];
    }

    /**
     * Items matching the search box (or the first few on sale), with what
     * is available in the register's warehouse.
     *
     * @return Collection<int, ProductVariant>
     */
    #[Computed]
    public function products(): Collection
    {
        $warehouseId = $this->session?->register->warehouse_id;
        $search = trim($this->search);

        return ProductVariant::whereSellable(ProductVariant::query())
            ->when($search !== '', fn (Builder $query) => ProductVariant::whereMatching($query, $search))
            ->with('product')
            ->withSum(['stockLevels as available_here' => fn (Builder $levels) => $levels->where('warehouse_id', $warehouseId)], 'available')
            ->orderBy('sku')
            ->limit(24)
            ->get();
    }

    /**
     * One scan: Enter from a USB scanner or the keyboard, or a code read by the camera.
     */
    public function scan(?string $code = null): void
    {
        $code = trim($code ?? $this->code);
        $this->code = '';

        if ($code === '' || ! $this->ensureSession()) {
            return;
        }

        $scanned = ScannedCode::find($code);

        if ($scanned === null) {
            $this->fail(__('pos.errors.not_found', ['code' => $code]));

            return;
        }

        $serial = $scanned->serial;

        if ($serial !== null && ($serial->status !== SerialStatus::InStock || $serial->warehouse_id !== $this->session?->register->warehouse_id)) {
            $this->fail(__('pos.errors.serial_unavailable', ['serial' => $serial->serial]));

            return;
        }

        $this->addToCart($scanned->variant, $serial?->serial);
    }

    /**
     * Tap on an item in the list.
     */
    public function add(int $variantId): void
    {
        $variant = ProductVariant::query()->with('product')->find($variantId);

        if ($variant !== null && $this->ensureSession()) {
            $this->addToCart($variant);
        }
    }

    public function increment(string $key): void
    {
        $this->step($key, 1);
    }

    public function decrement(string $key): void
    {
        $this->step($key, -1);
    }

    public function remove(string $key): void
    {
        unset($this->cart[$key]);
    }

    public function removeSerial(string $key, string $serial): void
    {
        if (! isset($this->cart[$key])) {
            return;
        }

        $serials = array_values(array_diff($this->cart[$key]['serials'], [$serial]));

        if ($serials === []) {
            $this->remove($key);

            return;
        }

        $this->cart[$key]['serials'] = $serials;
        $this->cart[$key]['quantity'] = (string) count($serials);
    }

    /**
     * Start a fresh cart (with a fresh key, so it is a new sale).
     */
    public function clearCart(): void
    {
        $this->cart = [];
        $this->customerId = null;
        $this->customerName = null;
        $this->cartKey = (string) Str::uuid();
    }

    public function newSale(): void
    {
        $this->clearCart();
        $this->lastSale = null;
    }

    /**
     * Quantities and discounts typed into the cart: junk is put back to something sensible.
     */
    public function updatedCart(mixed $value, string $path): void
    {
        [$key, $field] = array_pad(explode('.', $path, 2), 2, null);

        if (! isset($this->cart[$key])) {
            return;
        }

        if ($field === 'quantity' && rescue(fn () => Quantity::parse((string) $value), null, report: false) === null) {
            $this->cart[$key]['quantity'] = '1';
        }

        if ($field === 'discount_rate') {
            $discount = Percent::parse((string) $value);
            $max = CompletePosSale::maxDiscount(Tenant::user(), Tenant::company());

            if ($discount === null) {
                $this->cart[$key]['discount_rate'] = '0';
            } elseif ($discount->isGreaterThan($max)) {
                $this->cart[$key]['discount_rate'] = (string) $max;
                $this->fail(__('pos.errors.discount_limit', ['max' => $max]));
            }
        }
    }

    protected function getHeaderActions(): array
    {
        return [
            PosSessionResource::closeAction('closeSession', fn (): ?PosSession => $this->session, function (PosSession $closed): void {
                $this->newSale();
                unset($this->session);

                if (PosSessionResource::canView($closed)) {
                    $this->redirect(PosSessionResource::getUrl('view', ['record' => $closed]));
                }
            })
                ->color('gray')
                ->visible(fn (): bool => $this->session !== null)
                ->modalDescription(fn (): ?string => $this->cart === [] ? null : __('pos.help.close_with_cart')),
            Action::make('sessions')
                ->label(__('pos.sessions'))
                ->icon(Heroicon::OutlinedClock)
                ->color('gray')
                ->url(fn (): string => PosSessionResource::getUrl())
                ->visible(fn (): bool => PosSessionResource::canViewAny()),
        ];
    }

    public function openSessionAction(): Action
    {
        return Action::make('openSession')
            ->label(__('pos.actions.open_session'))
            ->icon(Heroicon::OutlinedLockOpen)
            ->size('lg')
            ->visible(fn (): bool => $this->session === null)
            ->modalWidth(Width::Medium)
            ->schema([
                Select::make('pos_register_id')
                    ->label(__('pos.register'))
                    ->options(fn (): array => PosRegister::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all())
                    ->default(fn (): ?int => PosRegister::query()->where('is_active', true)->whereDoesntHave('openSession')->orderBy('name')->value('id'))
                    ->required(),
                MoneyInput::make('opening_cash')
                    ->label(__('pos.fields.opening_cash'))
                    ->helperText(__('pos.help.opening_cash')),
            ])
            ->action(function (array $data): void {
                $register = PosRegister::query()->findOrFail($data['pos_register_id']);

                DomainActionRunner::run(
                    fn () => app(OpenPosSession::class)($register, Tenant::user(), $data['opening_cash'] ?? '0'),
                    __('pos.notifications.opened', ['register' => $register->name]),
                );

                unset($this->session);
            });
    }

    public function customerAction(): Action
    {
        return Action::make('customer')
            ->label(fn (): string => $this->customerName ?? __('sales.walk_in'))
            ->icon(Heroicon::OutlinedUser)
            ->color('gray')
            ->modalWidth(Width::Medium)
            ->fillForm(fn (): array => ['customer_id' => $this->customerId])
            ->schema([CustomerSelect::make()])
            ->action(function (array $data): void {
                $customer = filled($data['customer_id'] ?? null) ? Customer::query()->find($data['customer_id']) : null;
                $this->customerId = $customer?->id;
                $this->customerName = $customer?->name;
            });
    }

    public function checkoutAction(): Action
    {
        $charge = fn (): string => __('pos.actions.charge', ['amount' => MoneyFormatter::format($this->totals()['total'])]);

        return Action::make('checkout')
            ->label($charge)
            ->icon(Heroicon::OutlinedBanknotes)
            ->color('success')
            ->size('xl')
            ->extraAttributes(['class' => 'pos-charge'])
            ->disabled(fn (): bool => $this->cart === [] || $this->session === null)
            ->modalHeading($charge)
            ->modalWidth(Width::Medium)
            ->modalSubmitActionLabel(__('pos.actions.complete'))
            ->fillForm(['method' => PaymentMethod::Cash->value])
            ->schema([
                // The methods used at a till (bank transfers and cheques are taken in the back office).
                ToggleButtons::make('method')
                    ->label(__('pos.fields.method'))
                    ->options([
                        PaymentMethod::Cash->value => PaymentMethod::Cash->getLabel(),
                        PaymentMethod::Card->value => PaymentMethod::Card->getLabel(),
                        PaymentMethod::Mobile->value => PaymentMethod::Mobile->getLabel(),
                    ])
                    ->icons([
                        PaymentMethod::Cash->value => Heroicon::OutlinedBanknotes,
                        PaymentMethod::Card->value => Heroicon::OutlinedCreditCard,
                        PaymentMethod::Mobile->value => Heroicon::OutlinedDevicePhoneMobile,
                    ])
                    ->inline()
                    ->live()
                    ->required(),
                MoneyInput::make('tendered')
                    ->label(__('pos.fields.tendered'))
                    ->helperText(fn (Get $get): ?string => $this->changeFor($get('tendered')))
                    ->visible(fn (Get $get): bool => $get('method') === PaymentMethod::Cash->value)
                    ->default(null)
                    ->live(onBlur: true)
                    ->autofocus(),
                TextInput::make('reference')
                    ->label(__('pos.fields.reference'))
                    ->helperText(__('pos.help.reference'))
                    ->maxLength(100)
                    ->visible(fn (Get $get): bool => $get('method') !== PaymentMethod::Cash->value),
            ])
            ->action(function (array $data): void {
                $session = $this->session;

                if ($session === null) {
                    return;
                }

                $total = $this->totals()['total'];

                $order = DomainActionRunner::run(
                    fn (): SalesOrder => app(CompletePosSale::class)(
                        $session,
                        Tenant::user(),
                        array_values($this->cart),
                        $total->isZero() ? [] : [[
                            'method' => $data['method'],
                            'amount' => (string) $total->getAmount(),
                            'tendered' => $data['tendered'] ?? null,
                            'reference' => $data['reference'] ?? null,
                        ]],
                        $this->customerId,
                        $this->cartKey,
                    ),
                    fn (SalesOrder $order): string => __('pos.notifications.sold', ['number' => $order->number]),
                );

                if (! $order instanceof SalesOrder) {
                    return;
                }

                $change = $order->payments()->whereNotNull('tendered')->first()?->change();
                $this->clearCart();
                $this->lastSale = [
                    'number' => $order->number,
                    'change' => $change !== null && $change->isPositive() ? MoneyFormatter::format($change) : null,
                    'receipt' => PosReceiptController::url($order, print: true),
                ];
            });
    }

    /**
     * The camera scanner's script (resources/js/pos-scanner.js), added to this page only.
     */
    public static function scannerScript(): Htmlable
    {
        return app(Vite::class)(['resources/js/pos-scanner.js']);
    }

    private function changeFor(mixed $tendered): ?string
    {
        $total = $this->totals()['total'];
        $cash = EnteredAmount::parse(is_string($tendered) || is_int($tendered) ? $tendered : null, $total->getCurrency()->getCurrencyCode());

        if ($cash === null) {
            return null;
        }

        return $cash->isLessThan($total)
            ? __('pos.help.short', ['amount' => MoneyFormatter::format($total->minus($cash))])
            : __('pos.help.change', ['amount' => MoneyFormatter::format($cash->minus($total))]);
    }

    private function ensureSession(): bool
    {
        if ($this->session !== null) {
            return true;
        }

        $this->fail(__('pos.errors.no_session'));

        return false;
    }

    /**
     * One more of the item, or the scanned serial unit of it.
     */
    private function addToCart(ProductVariant $variant, ?string $serial = null): void
    {
        $item = ['item' => $variant->displayName()];

        if (! $variant->isSellable()) {
            $this->fail(__('sales.errors.item_inactive', $item));

            return;
        }

        $isSerial = $variant->product->tracking_mode === TrackingMode::Serial;

        if ($isSerial && $serial === null) {
            $this->fail(__('pos.errors.scan_serial', $item));

            return;
        }

        $key = 'v'.$variant->id;
        $line = $this->cart[$key] ?? ['variant_id' => $variant->id, 'quantity' => '0', 'discount_rate' => '0', 'serials' => []];

        if ($isSerial) {
            if (in_array($serial, $line['serials'], true)) {
                $this->fail(__('pos.errors.serial_in_cart', ['serial' => $serial]));

                return;
            }

            $line['serials'][] = $serial;
            $line['quantity'] = (string) count($line['serials']);
        } else {
            $line['quantity'] = Decimal::trim((string) Quantity::parse($line['quantity'], allowZero: true)->plus(1));
        }

        $this->cart[$key] = $line;
        $this->lastSale = null;
        $this->dispatch('pos-scanned');
    }

    private function step(string $key, int $by): void
    {
        if (! isset($this->cart[$key]) || $this->cart[$key]['serials'] !== []) {
            return;
        }

        $quantity = Quantity::parse($this->cart[$key]['quantity'])->plus($by);

        if ($quantity->isPositive()) {
            $this->cart[$key]['quantity'] = Decimal::trim((string) $quantity);
        } else {
            $this->remove($key);
        }
    }

    private function fail(string $message): void
    {
        Notification::make()->danger()->title($message)->duration(4000)->send();
        $this->dispatch('pos-scan-failed');
    }

    /**
     * The cart priced from the catalog, the way the order will price it:
     * once per request and cart.
     *
     * @return array{lines: list<array<string, mixed>>, totals: array{subtotal: Money, discount: Money, tax: Money, total: Money}}
     */
    private function pricedCart(): array
    {
        $hash = md5(serialize($this->cart));

        if ($this->priced !== null && $this->priced[0] === $hash) {
            return $this->priced[1];
        }

        $currency = $this->session->currency ?? Tenant::baseCurrency();
        $variants = ProductVariant::query()->with('product.taxRate')
            ->whereKey(array_column($this->cart, 'variant_id'))
            ->get()
            ->keyBy('id');
        $lines = [];
        $items = [];

        foreach ($this->cart as $key => $line) {
            $variant = $variants->get($line['variant_id']);

            if ($variant === null) {
                continue;
            }

            $item = SalesOrderItem::fromCatalog($variant, Quantity::parse($line['quantity']), Percent::parse($line['discount_rate']) ?? BigDecimal::zero());
            $items[] = $item;
            $lines[] = [
                'key' => $key,
                'name' => $variant->displayName(),
                'sku' => $variant->sku,
                'price' => MoneyFormatter::format($variant->price),
                'quantity' => Quantity::format($item->quantity),
                'serials' => $line['serials'],
                'serial' => $variant->product->tracking_mode === TrackingMode::Serial,
                'total' => MoneyFormatter::format(Money::of($item->net($currency), $currency)),
            ];
        }

        $this->priced = [$hash, ['lines' => $lines, 'totals' => SalesOrder::sumLines($items, $currency)]];

        return $this->priced[1];
    }
}

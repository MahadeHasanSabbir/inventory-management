<?php

namespace App\Filament\App\Resources\PurchaseOrders\Pages;

use App\Actions\Purchasing\ReceivePurchaseOrder;
use App\Enums\TrackingMode;
use App\Filament\App\Resources\PurchaseOrders\PurchaseOrderResource;
use App\Filament\App\Support\DomainActionRunner;
use App\Filament\App\Support\Inventory\StockItem;
use App\Filament\App\Support\Inventory\WarehouseSelect;
use App\Filament\App\Support\Tenant;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Support\Inventory\Quantity;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Exceptions\Halt;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Gate;

/**
 * Records a delivery against a placed order. Starts with one line per item
 * still to come, filled with what is outstanding; a batch item that arrived
 * in two lots gets a second line. Serial numbers are scanned one per unit.
 *
 * @property-read Schema $form
 */
class ReceiveGoods extends Page
{
    use InteractsWithRecord;

    protected static string $resource = PurchaseOrderResource::class;

    /**
     * @var array<string, mixed>|null
     */
    public ?array $data = [];

    public static function canAccess(array $parameters = []): bool
    {
        $record = $parameters['record'] ?? null;

        return $record instanceof PurchaseOrder && Gate::allows('receive', $record);
    }

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);

        $this->form->fill([
            'warehouse_id' => $this->order()->warehouse_id,
            'received_on' => Tenant::today(),
            'lines' => $this->outstandingItems()
                ->map(fn (PurchaseOrderItem $item): array => [
                    'purchase_order_item_id' => $item->id,
                    'quantity' => $item->variant->product->tracking_mode === TrackingMode::Serial ? null : Quantity::format((string) $item->outstanding()),
                    'serials' => [],
                ])
                ->values()
                ->all(),
        ]);
    }

    public function getTitle(): string|Htmlable
    {
        return __('purchasing.receive_title', ['number' => $this->order()->number, 'supplier' => $this->order()->supplier->name]);
    }

    public function getBreadcrumb(): string
    {
        return __('purchasing.actions.receive');
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->columns(1)
            ->components([
                Section::make()
                    ->columns(['default' => 1, 'md' => 3])
                    ->schema([
                        WarehouseSelect::make('warehouse_id', withDefault: false),
                        DatePicker::make('received_on')
                            ->label(__('purchasing.fields.received_on'))
                            ->required()
                            ->native(false)
                            ->maxDate(fn (): string => Tenant::today()),
                        TextInput::make('supplier_reference')
                            ->label(__('purchasing.fields.delivery_reference'))
                            ->helperText(__('purchasing.help.delivery_reference'))
                            ->maxLength(60),
                        Textarea::make('note')
                            ->label(__('purchasing.fields.note'))
                            ->rows(2)
                            ->maxLength(2000)
                            ->columnSpanFull(),
                    ]),
                Repeater::make('lines')
                    ->label(__('purchasing.fields.items'))
                    ->helperText(__('purchasing.help.receive'))
                    ->minItems(1)
                    ->reorderable(false)
                    ->addActionLabel(__('purchasing.actions.add_lot'))
                    ->columns(['default' => 1, 'md' => 2, 'lg' => 4])
                    ->itemLabel(fn (array $state): ?string => $this->lineLabel($state['purchase_order_item_id'] ?? null))
                    ->schema([
                        Select::make('purchase_order_item_id')
                            ->label(__('purchasing.fields.item'))
                            ->options(fn (): array => $this->outstandingItems()
                                ->mapWithKeys(fn (PurchaseOrderItem $item): array => [$item->id => (string) $this->lineLabel($item->id)])
                                ->all())
                            ->required()
                            ->live()
                            ->native(false)
                            ->columnSpan(['md' => 2]),
                        TextInput::make('quantity')
                            ->label(__('purchasing.fields.quantity_received'))
                            ->inputMode('decimal')
                            ->rule('numeric')
                            ->minValue(0)
                            ->rule('decimal:0,3')
                            ->hidden($this->tracks(TrackingMode::Serial)),
                        TextInput::make('lot_number')
                            ->label(__('inventory.fields.lot_number'))
                            ->maxLength(64)
                            ->required(fn (Get $get): bool => is_numeric($get('quantity')) && (float) $get('quantity') > 0)
                            ->visible($this->tracks(TrackingMode::Batch)),
                        DatePicker::make('manufactured_on')
                            ->label(__('inventory.fields.manufactured_on'))
                            ->native(false)
                            ->visible($this->tracks(TrackingMode::Batch)),
                        DatePicker::make('expires_on')
                            ->label(__('inventory.fields.expires_on'))
                            ->native(false)
                            ->afterOrEqual('manufactured_on')
                            ->visible($this->tracks(TrackingMode::Batch)),
                        TagsInput::make('serials')
                            ->label(__('inventory.fields.serials'))
                            ->helperText(__('inventory.help.serials'))
                            ->splitKeys(['Tab', ','])
                            ->reorderable(false)
                            ->columnSpanFull()
                            ->visible($this->tracks(TrackingMode::Serial)),
                    ]),
            ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('receive')
                ->footer([
                    Actions::make([
                        Action::make('receive')
                            ->label(__('purchasing.actions.post_receipt'))
                            ->icon(Heroicon::OutlinedInboxArrowDown)
                            ->color('success')
                            ->submit('receive')
                            ->keyBindings(['mod+s']),
                        Action::make('back')
                            ->label(__('filament-panels::resources/pages/create-record.form.actions.cancel.label'))
                            ->color('gray')
                            ->url(fn (): string => $this->getResourceUrl('view', ['record' => $this->order()])),
                    ])->sticky(),
                ]),
        ]);
    }

    public function receive(ReceivePurchaseOrder $receive): void
    {
        // Checked on the current status: the order may have been closed since the page opened.
        abort_unless(Gate::allows('receive', $this->order()->fresh()), 403);

        $data = $this->form->getState();

        try {
            DomainActionRunner::run(
                fn () => $receive($this->order(), Tenant::user(), $data, array_values($data['lines'] ?? [])),
                __('purchasing.notifications.received'),
            );
        } catch (Halt) {
            return;
        }

        $this->redirect($this->getResourceUrl('view', ['record' => $this->order()]));
    }

    private function order(): PurchaseOrder
    {
        /** @var PurchaseOrder $order */
        $order = $this->getRecord();

        // Relations do not survive between Livewire requests; load them once per request.
        if (! $order->relationLoaded('items')) {
            $order->load(['items.variant.product.unit', 'supplier', 'warehouse']);
        }

        return $order;
    }

    private function item(mixed $id): ?PurchaseOrderItem
    {
        return blank($id) ? null : $this->order()->items->firstWhere('id', (int) $id);
    }

    /**
     * @return Collection<int, PurchaseOrderItem>
     */
    private function outstandingItems(): Collection
    {
        return $this->order()->items->filter(fn (PurchaseOrderItem $item): bool => $item->outstanding()->isPositive());
    }

    /**
     * Whether a line's order item uses the tracking mode (for visible() and hidden()).
     */
    private function tracks(TrackingMode $mode): Closure
    {
        return fn (Get $get): bool => $this->item($get('purchase_order_item_id'))?->variant->product->tracking_mode === $mode;
    }

    private function lineLabel(mixed $itemId): ?string
    {
        $item = $this->item($itemId);

        return $item === null ? null : __('purchasing.receive_line', [
            'item' => StockItem::label($item->variant),
            'outstanding' => Quantity::format((string) $item->outstanding()),
        ]);
    }
}

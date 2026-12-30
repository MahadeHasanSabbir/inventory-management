<?php

namespace App\Filament\App\Resources\SalesOrders\Pages;

use App\Actions\Sales\ReturnSalesOrder;
use App\Enums\TrackingMode;
use App\Filament\App\Resources\SalesOrders\SalesOrderResource;
use App\Filament\App\Support\DomainActionRunner;
use App\Filament\App\Support\Inventory\StockItem;
use App\Filament\App\Support\Inventory\WarehouseSelect;
use App\Filament\App\Support\Tenant;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\SalesOrderItemAllocation;
use App\Support\Inventory\Quantity;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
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
 * Takes goods back from a shipped order. Starts with one line per item that
 * can still come back; serial items tick the units that came back, batch items
 * pick the lot (when they shipped from more than one). Damaged goods are
 * written off instead of restocked.
 *
 * @property-read Schema $form
 */
class ReturnGoods extends Page
{
    use InteractsWithRecord;

    protected static string $resource = SalesOrderResource::class;

    /**
     * @var array<string, mixed>|null
     */
    public ?array $data = [];

    public static function canAccess(array $parameters = []): bool
    {
        $record = $parameters['record'] ?? null;

        return $record instanceof SalesOrder && Gate::allows('returnGoods', $record);
    }

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);

        $this->form->fill([
            'warehouse_id' => $this->order()->warehouse_id,
            'returned_on' => Tenant::today(),
            'lines' => $this->returnableItems()
                ->map(fn (SalesOrderItem $item): array => [
                    'sales_order_item_id' => $item->id,
                    'quantity' => null,
                    'batch_id' => count($lots = $this->lotOptions($item->id)) === 1 ? array_key_first($lots) : null,
                    'serials' => [],
                    'restock' => true,
                ])
                ->values()
                ->all(),
        ]);
    }

    public function getTitle(): string|Htmlable
    {
        return __('sales.return_title', ['number' => $this->order()->number]);
    }

    public function getBreadcrumb(): string
    {
        return __('sales.actions.return');
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->columns(1)
            ->components([
                Section::make()
                    ->columns(['default' => 1, 'md' => 2])
                    ->schema([
                        WarehouseSelect::make('warehouse_id', __('sales.fields.return_into'), withDefault: false),
                        DatePicker::make('returned_on')
                            ->label(__('sales.fields.returned_on'))
                            ->required()
                            ->native(false)
                            ->maxDate(fn (): string => Tenant::today()),
                        Textarea::make('note')
                            ->label(__('sales.fields.note'))
                            ->rows(2)
                            ->maxLength(2000)
                            ->columnSpanFull(),
                    ]),
                Repeater::make('lines')
                    ->label(__('sales.fields.items'))
                    ->helperText(__('sales.help.return'))
                    ->minItems(1)
                    ->reorderable(false)
                    ->addActionLabel(__('sales.actions.add_line'))
                    ->columns(['default' => 1, 'md' => 2, 'lg' => 4])
                    ->itemLabel(fn (array $state): ?string => $this->lineLabel($state['sales_order_item_id'] ?? null))
                    ->schema([
                        Select::make('sales_order_item_id')
                            ->label(__('sales.fields.item'))
                            ->options(fn (): array => $this->returnableItems()
                                ->mapWithKeys(fn (SalesOrderItem $item): array => [$item->id => (string) $this->lineLabel($item->id)])
                                ->all())
                            ->required()
                            ->live()
                            ->native(false)
                            ->columnSpan(['md' => 2]),
                        TextInput::make('quantity')
                            ->label(__('sales.fields.quantity_returned'))
                            ->inputMode('decimal')
                            ->rule('numeric')
                            ->minValue(0)
                            ->rule('decimal:0,3')
                            ->hidden($this->tracks(TrackingMode::Serial)),
                        Select::make('batch_id')
                            ->label(__('sales.fields.lot'))
                            ->options(fn (Get $get): array => $this->lotOptions($get('sales_order_item_id')))
                            ->required(fn (Get $get): bool => is_numeric($get('quantity')) && (float) $get('quantity') > 0)
                            ->native(false)
                            ->visible($this->tracks(TrackingMode::Batch)),
                        Toggle::make('restock')
                            ->label(__('sales.fields.restock'))
                            ->helperText(__('sales.help.restock'))
                            ->default(true)
                            ->visible(fn (Get $get): bool => (bool) $this->item($get('sales_order_item_id'))?->variant->product->track_stock),
                        CheckboxList::make('serials')
                            ->label(__('sales.fields.serials'))
                            ->options(fn (Get $get): array => $this->serialOptions($get('sales_order_item_id')))
                            ->columns(['default' => 1, 'sm' => 2, 'lg' => 4])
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
                ->livewireSubmitHandler('saveReturn')
                ->footer([
                    Actions::make([
                        Action::make('saveReturn')
                            ->label(__('sales.actions.post_return'))
                            ->icon(Heroicon::OutlinedArrowUturnLeft)
                            ->submit('saveReturn')
                            ->keyBindings(['mod+s']),
                        Action::make('back')
                            ->label(__('filament-panels::resources/pages/create-record.form.actions.cancel.label'))
                            ->color('gray')
                            ->url(fn (): string => $this->getResourceUrl('view', ['record' => $this->order()])),
                    ])->sticky(),
                ]),
        ]);
    }

    public function saveReturn(ReturnSalesOrder $return): void
    {
        abort_unless(Gate::allows('returnGoods', $this->order()->fresh()), 403);

        $data = $this->form->getState();

        try {
            DomainActionRunner::run(
                fn () => $return($this->order(), Tenant::user(), $data, array_values($data['lines'] ?? [])),
                __('sales.notifications.returned'),
            );
        } catch (Halt) {
            return;
        }

        $this->redirect($this->getResourceUrl('view', ['record' => $this->order()]));
    }

    private function order(): SalesOrder
    {
        /** @var SalesOrder $order */
        $order = $this->getRecord();

        // Relations do not survive between Livewire requests; load them once per request.
        if (! $order->relationLoaded('items')) {
            $order->load(['items.variant.product.unit', 'items.allocations.batch', 'items.allocations.serialNumber']);
        }

        return $order;
    }

    private function item(mixed $id): ?SalesOrderItem
    {
        return blank($id) ? null : $this->order()->items->firstWhere('id', (int) $id);
    }

    /**
     * @return Collection<int, SalesOrderItem>
     */
    private function returnableItems(): Collection
    {
        return $this->order()->items->filter(fn (SalesOrderItem $item): bool => $item->returnable()->isPositive());
    }

    /**
     * @return Collection<int, SalesOrderItemAllocation>
     */
    private function openAllocations(mixed $itemId): Collection
    {
        return $this->item($itemId)?->openAllocations() ?? new Collection;
    }

    /**
     * Lots the item shipped from that can still take returns.
     *
     * @return array<int, string>
     */
    private function lotOptions(mixed $itemId): array
    {
        return $this->openAllocations($itemId)
            ->filter(fn (SalesOrderItemAllocation $allocation): bool => $allocation->batch !== null)
            ->mapWithKeys(fn (SalesOrderItemAllocation $allocation): array => [(int) $allocation->batch_id => $allocation->batch->label()])
            ->all();
    }

    /**
     * Shipped serials that have not come back, keyed by serial (what the return expects).
     *
     * @return array<string, string>
     */
    private function serialOptions(mixed $itemId): array
    {
        return $this->openAllocations($itemId)
            ->map(fn (SalesOrderItemAllocation $allocation): ?string => $allocation->serialNumber?->serial)
            ->filter()
            ->mapWithKeys(fn (string $serial): array => [$serial => $serial])
            ->all();
    }

    /**
     * Whether a line's item uses the tracking mode (for visible() and hidden()).
     */
    private function tracks(TrackingMode $mode): Closure
    {
        return fn (Get $get): bool => $this->item($get('sales_order_item_id'))?->variant->product->tracking_mode === $mode;
    }

    private function lineLabel(mixed $itemId): ?string
    {
        $item = $this->item($itemId);

        return $item === null ? null : __('sales.return_line', [
            'item' => StockItem::label($item->variant),
            'returnable' => Quantity::format((string) $item->returnable()),
        ]);
    }
}

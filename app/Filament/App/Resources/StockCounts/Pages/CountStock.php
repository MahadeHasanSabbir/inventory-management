<?php

namespace App\Filament\App\Resources\StockCounts\Pages;

use App\Actions\Inventory\AddStockCountLines;
use App\Actions\Inventory\PostStockCount;
use App\Actions\Inventory\ScanIntoStockCount;
use App\Enums\TrackingMode;
use App\Filament\App\Resources\StockCounts\StockCountResource;
use App\Filament\App\Support\Inventory\StockActionRunner;
use App\Filament\App\Support\Inventory\StockItem;
use App\Models\ProductVariant;
use App\Models\StockCount;
use App\Models\StockCountLine;
use App\Models\User;
use App\Services\Inventory\StockException;
use App\Support\Inventory\Quantity;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRelatedRecords;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\TextInputColumn;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Counting screen, built for a phone with a scanner: scan to add 1 (or tick
 * a serial), or type counted quantities in the list. Posting is separate
 * (managers and above).
 */
class CountStock extends ManageRelatedRecords
{
    protected static string $resource = StockCountResource::class;

    protected static string $relationship = 'lines';

    /**
     * @var array<string, mixed>|null
     */
    public ?array $scanData = [];

    public function mount(int|string $record): void
    {
        parent::mount($record);

        abort_unless($this->canCount(), 403);

        $this->getSchema('scanForm')?->fill();
    }

    public function getTitle(): string|Htmlable
    {
        /** @var StockCount $count */
        $count = $this->getRecord();

        return __('inventory.count').' '.$count->number.' · '.$count->warehouse->name;
    }

    public static function getNavigationLabel(): string
    {
        return __('inventory.count');
    }

    public function scanForm(Schema $schema): Schema
    {
        return $schema
            ->statePath('scanData')
            ->components([
                TextInput::make('code')
                    ->hiddenLabel()
                    ->placeholder(__('inventory.fields.scan'))
                    ->prefixIcon(Heroicon::OutlinedQrCode)
                    ->autofocus()
                    ->autocomplete(false)
                    ->maxLength(128)
                    ->extraInputAttributes(['enterkeyhint' => 'done']),
            ]);
    }

    /**
     * One scan (Enter from a scanner or the keyboard submits the form).
     */
    public function scan(): void
    {
        if (! $this->canCount()) {
            return;
        }

        $code = trim((string) ($this->scanData['code'] ?? ''));
        $this->getSchema('scanForm')?->fill();

        if ($code === '') {
            return;
        }

        /** @var StockCount $count */
        $count = $this->getRecord();

        try {
            $line = app(ScanIntoStockCount::class)($count, $code);
        } catch (StockException $exception) {
            Notification::make()->danger()->title($exception->getMessage())->send();

            return;
        }

        Notification::make()
            ->success()
            ->title(__('inventory.notifications.scanned', [
                'item' => $line->variant->displayName(),
                'counted' => Quantity::format($line->counted),
            ]))
            ->duration(2000)
            ->send();
    }

    public function content(Schema $schema): Schema
    {
        /** @var StockCount $count */
        $count = $this->getRecord();

        return $schema->components([
            Section::make()
                ->schema([
                    Form::make([EmbeddedSchema::make('scanForm')])
                        ->id('scan-form')
                        ->livewireSubmitHandler('scan'),
                    Text::make(__('inventory.help.count_post'))->color('gray'),
                    Text::make($count->note ?? '')->visible(filled($count->note)),
                ]),
            EmbeddedTable::make(),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['variant.product', 'batch']))
            ->defaultSort('id')
            ->paginated([25, 50, 100, 'all'])
            ->columns([
                TextColumn::make('item')
                    ->label(__('inventory.fields.item'))
                    ->state(fn (StockCountLine $record): string => $record->variant->displayName())
                    ->description(fn (StockCountLine $record): string => collect([$record->variant->sku, $record->batch?->label()])->filter()->implode(' · '))
                    ->wrap()
                    ->searchable(query: fn (Builder $query, string $search) => $query->whereHas('variant', fn (Builder $variant) => ProductVariant::whereMatching($variant, $search))),
                TextColumn::make('expected')
                    ->label(__('inventory.fields.expected'))
                    ->formatStateUsing(fn ($state): string => Quantity::format($state))
                    ->alignEnd()
                    ->visibleFrom('sm'),
                TextInputColumn::make('counted')
                    ->label(__('inventory.fields.counted'))
                    ->inputMode('decimal')
                    ->rules(['nullable', 'numeric', 'min:0', 'decimal:0,3'])
                    // Serial items are counted by scanning their serial numbers.
                    ->disabled(fn (StockCountLine $record): bool => ! $this->canCount() || $record->variant->product->tracking_mode === TrackingMode::Serial)
                    ->extraInputAttributes(['class' => 'text-end'])
                    ->width('8rem'),
                TextColumn::make('difference')
                    ->label(__('inventory.fields.difference'))
                    ->state(fn (StockCountLine $record): string => StockCountResource::difference($record))
                    ->color(fn (StockCountLine $record): ?string => StockCountResource::differenceColor($record))
                    ->alignEnd(),
            ])
            ->headerActions([
                Action::make('fill')
                    ->label(__('inventory.actions.fill_lines'))
                    ->visible(fn (): bool => $this->canCount())
                    ->icon(Heroicon::OutlinedListBullet)
                    ->color('gray')
                    ->schema([StockCountResource::categoryField()])
                    ->action(function (array $data): void {
                        /** @var StockCount $count */
                        $count = $this->getRecord();
                        $added = app(AddStockCountLines::class)($count, filled($data['category_id'] ?? null) ? (int) $data['category_id'] : null);

                        Notification::make()->success()->title(trans_choice('inventory.notifications.lines_added', $added, ['count' => $added]))->send();
                    }),
                Action::make('addItem')
                    ->label(__('inventory.actions.scan'))
                    ->visible(fn (): bool => $this->canCount())
                    ->icon(Heroicon::OutlinedPlus)
                    ->color('gray')
                    ->schema([
                        StockItem::select(),
                        Select::make('batch_id')
                            ->label(__('inventory.fields.batch'))
                            ->options(fn (Get $get): array => StockItem::batchOptions($get('product_variant_id')))
                            ->visible(StockItem::tracks(TrackingMode::Batch))
                            ->required(),
                    ])
                    ->action(fn (array $data) => $this->addLine((int) $data['product_variant_id'], filled($data['batch_id'] ?? null) ? (int) $data['batch_id'] : null)),
            ])
            ->recordActions([
                Action::make('noneFound')
                    ->label(__('inventory.actions.mark_none_found'))
                    ->icon(Heroicon::OutlinedXCircle)
                    ->color('gray')
                    ->iconButton()
                    ->visible(fn (StockCountLine $record): bool => $this->canCount() && $record->variant->product->tracking_mode === TrackingMode::Serial)
                    ->action(fn (StockCountLine $record) => $record->forceFill(['serials' => [], 'counted' => '0'])->save()),
                DeleteAction::make()->iconButton()->visible(fn (): bool => $this->canCount()),
            ])
            ->emptyStateHeading(__('inventory.help.count_lines'))
            ->emptyStateIcon(Heroicon::OutlinedClipboardDocumentCheck);
    }

    private function addLine(int $variantId, ?int $batchId): void
    {
        /** @var StockCount $count */
        $count = $this->getRecord();
        $count->lineFor($variantId, $batchId);
    }

    /**
     * Still a draft the user may count (checked on every request, not only on load).
     */
    private function canCount(): bool
    {
        return StockCountResource::canEdit($this->getRecord());
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('post')
                ->label(__('inventory.actions.post'))
                ->icon(Heroicon::OutlinedCheckCircle)
                ->color('success')
                ->requiresConfirmation()
                ->modalDescription(__('inventory.confirm.post_count'))
                ->authorize('post')
                ->action(function (StockCount $record): void {
                    /** @var User $user */
                    $user = auth()->user();

                    StockActionRunner::run(fn () => app(PostStockCount::class)($record, $user), __('inventory.notifications.posted'));
                    $this->redirect(StockCountResource::getUrl('view', ['record' => $record]));
                }),
            DeleteAction::make()
                ->successRedirectUrl(StockCountResource::getUrl('index')),
        ];
    }
}

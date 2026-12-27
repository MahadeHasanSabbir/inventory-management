<?php

namespace App\Filament\App\Pages;

use App\Filament\App\Support\Forms\ImageUpload;
use App\Filament\App\Support\Forms\TranslatableInput;
use App\Filament\App\Support\Tenant;
use App\Models\Storefront;
use App\Rules\BdMobile;
use App\Rules\ShopAddress;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

/**
 * The online shop's settings: open or closed, its look, contact details,
 * payment methods and analytics.
 *
 * @property-read Schema $form
 */
class ManageStorefront extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingStorefront;

    protected static ?int $navigationSort = 10;

    protected static ?string $slug = 'online-shop';

    /**
     * @var array<string, mixed>|null
     */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return Tenant::allows('shop.manage');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('navigation.online_shop');
    }

    public static function getNavigationLabel(): string
    {
        return __('shop.settings.title');
    }

    public function getTitle(): string
    {
        return __('shop.settings.title');
    }

    public function mount(): void
    {
        $this->form->fill($this->storefront()->attributesToArray());
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('save')
                ->footer([
                    Actions::make([
                        Action::make('save')
                            ->label(__('shop.settings.save'))
                            ->submit('save')
                            ->keyBindings(['mod+s']),
                    ])->key('form-actions'),
                ]),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        $columns = ['default' => 1, 'md' => 2];
        $url = fn (string $name): TextInput => TextInput::make("{$name}_url")
            ->label(ucfirst($name))
            ->placeholder('https://')
            ->url()
            ->startsWith('https://')
            ->maxLength(255);

        // Who decides where the customers' money goes, and where they come back to. Disabled fields aren't saved.
        $payments = Tenant::allows('shop.payments');

        return $schema
            ->model($this->storefront())
            ->statePath('data')
            ->components([
                Section::make(__('shop.settings.shop'))
                    ->columns($columns)
                    ->schema([
                        Toggle::make('is_open')
                            ->label(__('shop.settings.is_open'))
                            ->helperText(__('shop.settings.is_open_help'))
                            ->columnSpanFull(),
                        TextInput::make('name')->label(__('shop.settings.name'))->required()->maxLength(120),
                        TextInput::make('url')
                            ->label(__('shop.settings.url'))
                            ->helperText(__('shop.settings.url_help'))
                            ->placeholder('https://')
                            ->maxLength(255)
                            ->rule(new ShopAddress)
                            ->disabled(! $payments),
                        TranslatableInput::make('tagline', __('shop.settings.tagline'), required: false, maxLength: 120),
                        TranslatableInput::make('notice', __('shop.settings.notice'), required: false, maxLength: 160),
                    ]),
                Section::make(__('shop.settings.look'))
                    ->columns($columns)
                    ->schema([
                        ImageUpload::make('logo_path', 'shop')
                            ->label(__('company.fields.logo'))
                            ->maxSize(1024)
                            ->columnSpanFull(),
                        ColorPicker::make('primary_color')->label(__('shop.settings.primary_color'))->required()->regex('/^#[0-9a-f]{6}$/i'),
                        ColorPicker::make('accent_color')->label(__('shop.settings.accent_color'))->required()->regex('/^#[0-9a-f]{6}$/i'),
                    ]),
                Section::make(__('shop.settings.contact'))
                    ->columns($columns)
                    ->schema([
                        TextInput::make('phone')->label(__('company.fields.phone'))->tel()->maxLength(50),
                        TextInput::make('email')->label(__('company.fields.email'))->email()->maxLength(255),
                        TranslatableInput::make('address', __('company.fields.address'), required: false, multiline: true, maxLength: 300),
                        TextInput::make('whatsapp')->label('WhatsApp')->helperText(__('shop.settings.whatsapp_help'))->tel()->maxLength(20)->rule(new BdMobile),
                        $url('facebook'),
                        $url('instagram'),
                        $url('youtube')->label('YouTube'),
                    ]),
                Section::make(__('shop.settings.payment'))
                    ->description($payments ? null : __('shop.settings.payment_locked'))
                    ->columns($columns)
                    ->schema([
                        Toggle::make('cod_enabled')->label(__('shop.settings.cod'))->columnSpanFull(),
                        TextInput::make('cod_cancel_days')
                            ->label(__('shop.settings.cod_cancel_days'))
                            ->helperText(__('shop.settings.cod_cancel_days_help'))
                            ->integer()
                            ->minValue(1)
                            ->maxValue(60)
                            ->inputMode('numeric')
                            ->suffix(__('shop.settings.days'))
                            ->columnSpanFull(),
                        Toggle::make('sslcommerz_enabled')
                            ->label(__('shop.settings.sslcommerz'))
                            ->helperText(__('shop.settings.sslcommerz_help'))
                            ->live()
                            ->disabled(! $payments)
                            ->columnSpanFull(),
                        TextInput::make('sslcommerz_store_id')
                            ->label(__('shop.settings.sslcommerz_store_id'))
                            ->maxLength(100)
                            ->autocomplete(false)
                            ->disabled(! $payments)
                            ->required(fn (Get $get): bool => (bool) $get('sslcommerz_enabled')),
                        // Never sent to the browser once saved; left empty, it stays.
                        TextInput::make('sslcommerz_store_password')
                            ->label(__('shop.settings.sslcommerz_store_password'))
                            ->helperText(fn (): ?string => $this->hasPassword() ? __('shop.settings.password_saved') : null)
                            ->password()
                            ->autocomplete('new-password')
                            ->disabled(! $payments)
                            ->maxLength(200)
                            ->dehydrated(fn (?string $state): bool => $payments && filled($state))
                            ->required(fn (Get $get): bool => $get('sslcommerz_enabled') && ! $this->hasPassword()),
                        Toggle::make('sslcommerz_sandbox')
                            ->label(__('shop.settings.sslcommerz_sandbox'))
                            ->helperText(__('shop.settings.sslcommerz_sandbox_help'))
                            ->disabled(! $payments)
                            ->columnSpanFull(),
                    ]),
                Section::make(__('shop.settings.analytics'))
                    ->description(__('shop.settings.analytics_help'))
                    ->columns($columns)
                    ->collapsed()
                    ->schema([
                        TextInput::make('ga4_id')->label('Google Analytics 4')->placeholder('G-XXXXXXXXXX')->regex('/^G-[A-Z0-9]{4,15}$/'),
                        TextInput::make('meta_pixel_id')->label('Meta Pixel')->inputMode('numeric')->regex('/^\d{10,20}$/'),
                    ]),
            ]);
    }

    public function save(): void
    {
        $this->storefront()->fill($this->form->getState())->save();
        $this->data['sslcommerz_store_password'] = null;

        Notification::make()->success()->title(__('shop.settings.saved'))->send();
    }

    private function storefront(): Storefront
    {
        return Storefront::currentOrNew(Tenant::company());
    }

    private function hasPassword(): bool
    {
        return filled($this->storefront()->sslcommerz_store_password);
    }
}

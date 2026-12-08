<?php

namespace App\Filament\App\Pages\Tenancy;

use App\Filament\App\Concerns\CompanyFormFields;
use App\Models\Company;
use App\Models\User;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Pages\Tenancy\EditTenantProfile;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;

class EditCompanyProfile extends EditTenantProfile
{
    use CompanyFormFields;

    public static function getLabel(): string
    {
        return __('company.profile');
    }

    public static function canView(Model $tenant): bool
    {
        $user = auth()->user();

        return $user instanceof User
            && $tenant instanceof Company
            && $user->hasCompanyPermission($tenant, 'company.update');
    }

    /**
     * Merge the edited settings into the stored ones, so keys this form does not show are kept.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        /** @var Company $company */
        $company = $this->tenant;

        $data['settings'] = array_replace_recursive($company->settings ?? [], $data['settings'] ?? []);

        return $data;
    }

    /**
     * A whole number of days under settings.inventory (see the matching Company getters).
     */
    private static function daysField(string $key): TextInput
    {
        return TextInput::make("settings.inventory.{$key}")
            ->label(__("inventory.fields.{$key}"))
            ->helperText(__("inventory.help.{$key}"))
            ->integer()
            ->minValue(0)
            ->maxValue(365)
            // Companies that never saved the setting show (and keep) the default.
            ->formatStateUsing(fn (mixed $state): mixed => $state ?? Company::INVENTORY_DEFAULTS[$key])
            ->required();
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('company.sections.details'))
                ->columns(['default' => 1, 'md' => 2])
                ->schema([
                    static::nameField(),
                    FileUpload::make('logo_path')
                        ->label(__('company.fields.logo'))
                        ->image()
                        ->disk('public')
                        ->directory('company-logos')
                        ->maxSize(1024),
                    TextInput::make('email')->label(__('company.fields.email'))->email()->maxLength(255),
                    TextInput::make('phone')->label(__('company.fields.phone'))->tel()->maxLength(50),
                    TextInput::make('tax_number')->label(__('company.fields.tax_number'))->maxLength(100),
                    Textarea::make('address')->label(__('company.fields.address'))->rows(3)->columnSpanFull(),
                ]),
            Section::make(__('company.sections.regional'))
                ->columns(['default' => 1, 'md' => 2])
                ->schema([
                    // Country and base currency drive billing and every stored amount, so they are fixed after registration.
                    static::countryField()->disabled()->dehydrated(false),
                    static::currencyField()->disabled()->dehydrated(false),
                    static::timezoneField(),
                    static::localeField(),
                ]),
            Section::make(__('inventory.company.section'))
                ->columns(['default' => 1, 'md' => 3])
                ->schema([
                    self::daysField('expiry_alert_days'),
                    self::daysField('review_period_days'),
                    self::daysField('default_lead_time_days'),
                ]),
            Section::make(__('company.sections.security'))
                ->schema([
                    Toggle::make('settings.security.require_mfa_for_admins')
                        ->label(__('company.fields.require_mfa_for_admins'))
                        ->helperText(__('company.help.require_mfa_for_admins')),
                ]),
        ]);
    }
}

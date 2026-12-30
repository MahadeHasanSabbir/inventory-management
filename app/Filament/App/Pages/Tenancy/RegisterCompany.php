<?php

namespace App\Filament\App\Pages\Tenancy;

use App\Enums\CompanyRole;
use App\Filament\App\Concerns\CompanyFormFields;
use App\Models\Company;
use App\Models\User;
use App\Models\Warehouse;
use Filament\Pages\Tenancy\RegisterTenant;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;

class RegisterCompany extends RegisterTenant
{
    use CompanyFormFields;

    public static function getLabel(): string
    {
        return __('company.register');
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            static::nameField(),
            static::countryField(),
            Grid::make(['default' => 1, 'sm' => 2])->schema([
                static::currencyField(),
                static::localeField(),
            ]),
            static::timezoneField()->default(config('app.timezone')),
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRegistration(array $data): Model
    {
        /** @var User $user */
        $user = auth()->user();

        $company = Company::query()->create($data);
        $company->addMember($user, CompanyRole::Owner);

        // Every company starts with one warehouse, so stock can be recorded straight away.
        Warehouse::ensureDefaultFor($company);

        $user->forceFill(['last_company_id' => $company->id])->save();

        return $company;
    }
}

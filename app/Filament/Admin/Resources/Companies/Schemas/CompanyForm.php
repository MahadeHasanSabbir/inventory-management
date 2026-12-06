<?php

namespace App\Filament\Admin\Resources\Companies\Schemas;

use App\Models\Company;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class CompanyForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(['default' => 1, 'md' => 2])
            ->components([
                TextInput::make('name')
                    ->label(__('company.fields.name'))
                    ->required()
                    ->maxLength(120),
                Select::make('billing_gateway')
                    ->label(__('company.fields.billing_gateway'))
                    ->helperText(__('company.help.billing_gateway'))
                    ->options([
                        Company::GATEWAY_STRIPE => 'Stripe',
                        Company::GATEWAY_SSLCOMMERZ => 'SSLCommerz',
                    ])
                    ->required()
                    ->native(false),
            ]);
    }
}

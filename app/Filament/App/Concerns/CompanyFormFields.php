<?php

namespace App\Filament\App\Concerns;

use App\Support\Localization\Locales;
use App\Support\Localization\Regions;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;

/**
 * Company fields shared by registration and the company profile.
 */
trait CompanyFormFields
{
    protected static function nameField(): TextInput
    {
        return TextInput::make('name')
            ->label(__('company.fields.name'))
            ->required()
            ->maxLength(120);
    }

    protected static function countryField(): Select
    {
        return Select::make('country')
            ->label(__('company.fields.country'))
            ->options(fn (): array => Regions::countries())
            ->searchable()
            ->required()
            ->live()
            ->afterStateUpdated(function (?string $state, Set $set, Get $get): void {
                if ($currency = Regions::currencyForCountry($state)) {
                    $set('base_currency', $currency);
                }

                if ($timezone = Regions::timezoneForCountry($state)) {
                    $set('timezone', $timezone);
                }
            });
    }

    protected static function currencyField(): Select
    {
        return Select::make('base_currency')
            ->label(__('company.fields.base_currency'))
            ->helperText(__('company.help.base_currency'))
            ->options(fn (): array => Regions::currencies())
            ->searchable()
            ->required();
    }

    protected static function timezoneField(): Select
    {
        return Select::make('timezone')
            ->label(__('company.fields.timezone'))
            ->options(fn (): array => Regions::timezones())
            ->searchable()
            ->required();
    }

    protected static function localeField(): Select
    {
        return Select::make('default_locale')
            ->label(__('company.fields.default_locale'))
            ->options(fn (): array => Locales::options())
            ->default(fn (): string => app()->getLocale())
            ->required()
            ->native(false);
    }
}

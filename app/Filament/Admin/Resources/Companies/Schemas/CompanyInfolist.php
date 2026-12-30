<?php

namespace App\Filament\Admin\Resources\Companies\Schemas;

use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class CompanyInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()
                ->columns(['default' => 1, 'md' => 2])
                ->schema([
                    TextEntry::make('name')->label(__('company.fields.name')),
                    TextEntry::make('slug')->label(__('company.fields.slug')),
                    TextEntry::make('country')->label(__('company.fields.country')),
                    TextEntry::make('base_currency')->label(__('company.fields.base_currency')),
                    TextEntry::make('timezone')->label(__('company.fields.timezone')),
                    TextEntry::make('default_locale')->label(__('company.fields.default_locale')),
                    TextEntry::make('billing_gateway')->label(__('company.fields.billing_gateway'))->badge(),
                    TextEntry::make('users_count')->label(__('company.fields.members'))->state(fn ($record) => $record->users()->count()),
                    TextEntry::make('created_at')->label(__('company.fields.created_at'))->dateTime(),
                    TextEntry::make('suspended_at')->label(__('company.fields.suspended_at'))->dateTime()->placeholder('—'),
                ]),
        ]);
    }
}

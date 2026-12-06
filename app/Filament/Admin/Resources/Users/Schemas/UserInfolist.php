<?php

namespace App\Filament\Admin\Resources\Users\Schemas;

use App\Models\User;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class UserInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()
                ->columns(['default' => 1, 'md' => 2])
                ->schema([
                    TextEntry::make('name')->label(__('team.fields.name')),
                    TextEntry::make('email')->label(__('team.fields.email')),
                    TextEntry::make('locale')->label(__('profile.language'))->placeholder('—'),
                    IconEntry::make('is_super_admin')->label(__('admin.super_admin'))->boolean(),
                    IconEntry::make('mfa')
                        ->label(__('admin.mfa_enabled'))
                        ->state(fn (User $record): bool => filled($record->getAppAuthenticationSecret()) || $record->hasEmailAuthentication())
                        ->boolean(),
                    TextEntry::make('email_verified_at')->label(__('admin.email_verified_at'))->dateTime()->placeholder('—'),
                    TextEntry::make('companies.name')->label(__('company.companies'))->badge()->columnSpanFull(),
                    TextEntry::make('created_at')->label(__('company.fields.created_at'))->dateTime(),
                ]),
        ]);
    }
}

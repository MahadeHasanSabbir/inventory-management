<?php

namespace App\Filament\Admin\Resources\Users\Tables;

use App\Models\User;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class UsersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->withCount('companies'))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('name')
                    ->label(__('team.fields.name'))
                    ->description(fn (User $record): string => $record->email)
                    ->searchable(['name', 'email'])
                    ->sortable(),
                TextColumn::make('companies_count')->label(__('company.companies'))->numeric()->visibleFrom('md'),
                IconColumn::make('is_super_admin')->label(__('admin.super_admin'))->boolean()->visibleFrom('md'),
                TextColumn::make('created_at')->label(__('company.fields.created_at'))->date()->sortable()->visibleFrom('lg'),
            ])
            ->filters([
                TernaryFilter::make('is_super_admin')->label(__('admin.super_admin')),
            ])
            ->recordActions([
                ViewAction::make(),
            ]);
    }
}

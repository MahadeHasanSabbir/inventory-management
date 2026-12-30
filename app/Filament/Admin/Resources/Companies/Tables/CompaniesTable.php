<?php

namespace App\Filament\Admin\Resources\Companies\Tables;

use App\Models\Company;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class CompaniesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->withCount('users'))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('name')
                    ->label(__('company.fields.name'))
                    ->description(fn (Company $record): string => $record->slug)
                    ->searchable(['name', 'slug'])
                    ->sortable(),
                TextColumn::make('country')->label(__('company.fields.country'))->visibleFrom('md'),
                TextColumn::make('base_currency')->label(__('company.fields.base_currency'))->visibleFrom('md'),
                TextColumn::make('billing_gateway')->label(__('company.fields.billing_gateway'))->badge()->visibleFrom('lg'),
                TextColumn::make('users_count')->label(__('company.fields.members'))->numeric()->sortable()->visibleFrom('md'),
                IconColumn::make('suspended_at')
                    ->label(__('company.fields.active'))
                    ->state(fn (Company $record): bool => ! $record->isSuspended())
                    ->boolean()->visibleFrom('md'),
                TextColumn::make('created_at')->label(__('company.fields.created_at'))->date()->sortable()->visibleFrom('lg'),
            ])
            ->filters([
                TernaryFilter::make('suspended')
                    ->label(__('company.fields.suspended_at'))
                    ->nullable()
                    ->attribute('suspended_at'),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
                Action::make('suspend')
                    ->label(__('company.suspend'))
                    ->icon(Heroicon::OutlinedPauseCircle)
                    ->color('danger')
                    ->requiresConfirmation()
                    ->hidden(fn (Company $record): bool => $record->isSuspended())
                    ->action(fn (Company $record) => $record->forceFill(['suspended_at' => now()])->save()),
                Action::make('unsuspend')
                    ->label(__('company.unsuspend'))
                    ->icon(Heroicon::OutlinedPlayCircle)
                    ->color('success')
                    ->requiresConfirmation()
                    ->visible(fn (Company $record): bool => $record->isSuspended())
                    ->action(fn (Company $record) => $record->forceFill(['suspended_at' => null])->save()),
            ]);
    }
}

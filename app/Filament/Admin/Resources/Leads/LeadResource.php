<?php

namespace App\Filament\Admin\Resources\Leads;

use App\Enums\LeadStatus;
use App\Filament\Admin\Resources\Leads\Pages\ListLeads;
use App\Models\Lead;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/**
 * Contact-form messages from the public site, worked through by status.
 */
class LeadResource extends Resource
{
    protected static ?string $model = Lead::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedInboxArrowDown;

    protected static ?int $navigationSort = 30;

    public static function getModelLabel(): string
    {
        return __('site.admin.lead');
    }

    public static function getPluralModelLabel(): string
    {
        return __('site.admin.leads');
    }

    public static function getNavigationBadge(): ?string
    {
        $new = Lead::query()->where('status', LeadStatus::New)->count();

        return $new > 0 ? (string) $new : null;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('name')
                    ->label(__('site.contact.fields.name'))
                    ->description(fn (Lead $record): string => $record->email)
                    ->searchable(['name', 'email', 'company_name']),
                TextColumn::make('company_name')
                    ->label(__('site.contact.fields.company_name'))
                    ->placeholder('—')
                    ->visibleFrom('md'),
                TextColumn::make('message')
                    ->label(__('site.contact.fields.message'))
                    ->limit(60)
                    ->visibleFrom('lg'),
                TextColumn::make('status')
                    ->label(__('site.admin.fields.status'))
                    ->badge()->visibleFrom('sm'),
                TextColumn::make('created_at')
                    ->label(__('site.admin.fields.received'))
                    ->since()
                    ->sortable()
                    ->visibleFrom('sm'),
            ])
            ->filters([
                SelectFilter::make('status')->label(__('site.admin.fields.status'))->options(LeadStatus::class),
            ])
            ->recordActions([
                Action::make('open')
                    ->label(__('site.contact.fields.message'))
                    ->icon(Heroicon::OutlinedEye)
                    ->color('gray')
                    ->modalHeading(fn (Lead $record): string => $record->name)
                    ->modalSubmitAction(false)
                    ->schema([
                        TextEntry::make('email')->label(__('site.contact.fields.email'))->copyable(),
                        TextEntry::make('phone')->label(__('site.contact.fields.phone'))->placeholder('—'),
                        TextEntry::make('company_name')->label(__('site.contact.fields.company_name'))->placeholder('—'),
                        TextEntry::make('locale')->label(__('site.admin.fields.language')),
                        TextEntry::make('message')->label(__('site.contact.fields.message'))->prose(),
                    ])
                    ->extraModalFooterActions(fn (Lead $record): array => [
                        Action::make('reply')
                            ->label(__('site.admin.fields.reply'))
                            ->icon(Heroicon::OutlinedEnvelope)
                            ->url('mailto:'.$record->email),
                    ]),
                ActionGroup::make(collect(LeadStatus::cases())->map(fn (LeadStatus $status): Action => Action::make('mark_'.$status->value)
                    ->label($status->getLabel())
                    ->hidden(fn (Lead $record): bool => $record->status === $status)
                    ->action(fn (Lead $record) => $record->update(['status' => $status])))->all())
                    ->label(__('site.admin.mark'))
                    ->icon(Heroicon::OutlinedTag),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListLeads::route('/'),
        ];
    }
}

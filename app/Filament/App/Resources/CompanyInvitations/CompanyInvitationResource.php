<?php

namespace App\Filament\App\Resources\CompanyInvitations;

use App\Filament\App\Resources\CompanyInvitations\Pages\ListCompanyInvitations;
use App\Filament\App\Resources\CompanyInvitations\Tables\CompanyInvitationsTable;
use App\Models\Company;
use App\Models\CompanyInvitation;
use App\Models\User;
use BackedEnum;
use Filament\Facades\Filament;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Pending invitations. Created from the Team page; here they can be resent or revoked.
 */
class CompanyInvitationResource extends Resource
{
    protected static ?string $model = CompanyInvitation::class;

    protected static ?string $tenantRelationshipName = 'invitations';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedEnvelope;

    protected static ?int $navigationSort = 91;

    protected static ?string $slug = 'invitations';

    public static function getNavigationGroup(): ?string
    {
        return __('navigation.settings');
    }

    public static function getModelLabel(): string
    {
        return __('team.invitation');
    }

    public static function getPluralModelLabel(): string
    {
        return __('team.invitations');
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->whereNull('accepted_at');
    }

    public static function canViewAny(): bool
    {
        return static::allows('members.view');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return static::allows('members.invite');
    }

    public static function allows(string $permission): bool
    {
        $user = Filament::auth()->user();
        $company = Filament::getTenant();

        return $user instanceof User
            && $company instanceof Company
            && $user->hasCompanyPermission($company, $permission);
    }

    public static function table(Table $table): Table
    {
        return CompanyInvitationsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCompanyInvitations::route('/'),
        ];
    }
}

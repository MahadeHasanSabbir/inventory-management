<?php

namespace App\Filament\App\Resources\CompanyInvitations\Pages;

use App\Filament\App\Resources\CompanyInvitations\CompanyInvitationResource;
use App\Filament\App\Support\InviteMemberAction;
use Filament\Resources\Pages\ListRecords;

class ListCompanyInvitations extends ListRecords
{
    protected static string $resource = CompanyInvitationResource::class;

    protected function getHeaderActions(): array
    {
        return [
            InviteMemberAction::make(),
        ];
    }
}

<?php

namespace App\Filament\Admin\Resources\BlockedIps\Pages;

use App\Filament\Admin\Resources\BlockedIps\BlockedIpResource;
use App\Filament\Admin\Support\BlockIpForm;
use App\Models\BlockedIp;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Filament\Support\Enums\Width;

class ManageBlockedIps extends ManageRecords
{
    protected static string $resource = BlockedIpResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label(__('security.blocked_ips.block'))
                ->modalHeading(__('security.blocked_ips.block'))
                ->modalWidth(Width::Medium)
                ->modalSubmitActionLabel(__('security.blocked_ips.block'))
                ->createAnother(false)
                ->using(fn (array $data): BlockedIp => BlockIpForm::save($data))
                ->successNotificationTitle(__('security.blocked_ips.blocked')),
        ];
    }
}

<?php

namespace App\Console\Commands;

use App\Support\Permissions\SyncPermissions;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('app:sync-permissions')]
#[Description('Create or update roles and permissions from the PermissionRegistry')]
class SyncPermissionsCommand extends Command
{
    public function handle(SyncPermissions $sync): int
    {
        $sync();

        $this->components->info('Roles and permissions are in sync.');

        return self::SUCCESS;
    }
}

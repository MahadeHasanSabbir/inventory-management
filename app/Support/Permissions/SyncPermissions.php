<?php

namespace App\Support\Permissions;

use App\Enums\CompanyRole;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Writes the registry to the permission tables. Safe to run repeatedly.
 */
final class SyncPermissions
{
    public function __invoke(): void
    {
        $registrar = app(PermissionRegistrar::class);
        $registrar->forgetCachedPermissions();

        $previousTeam = getPermissionsTeamId();
        setPermissionsTeamId(null);

        try {
            foreach (PermissionRegistry::all() as $name) {
                Permission::findOrCreate($name, 'web');
            }

            Permission::query()
                ->where('guard_name', 'web')
                ->whereNotIn('name', PermissionRegistry::all())
                ->delete();

            foreach (CompanyRole::cases() as $case) {
                $role = Role::query()->firstOrCreate([
                    'name' => $case->value,
                    'guard_name' => 'web',
                    config('permission.column_names.team_foreign_key') => null,
                ]);

                $role->syncPermissions(PermissionRegistry::forRole($case));
            }
        } finally {
            setPermissionsTeamId($previousTeam);
            $registrar->forgetCachedPermissions();
        }
    }
}

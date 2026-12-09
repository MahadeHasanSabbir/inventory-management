<?php

namespace App\Support\Inventory;

use App\Enums\CompanyRole;
use App\Models\Company;
use App\Models\User;
use App\Support\Permissions\PermissionRegistry;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\Builder;

/**
 * Who hears about something in a company: members whose role grants a
 * permission (by default inventory.post, for stock problems).
 */
final class AlertRecipients
{
    public const string PERMISSION = 'inventory.post';

    /**
     * @return Collection<int, User>
     */
    public static function for(Company $company, string $permission = self::PERMISSION): Collection
    {
        $tables = config('permission.table_names');
        $columns = config('permission.column_names');

        $roles = collect(CompanyRole::cases())
            ->filter(fn (CompanyRole $role): bool => in_array($permission, PermissionRegistry::forRole($role), true))
            ->map(fn (CompanyRole $role): string => $role->value)
            ->values()
            ->all();

        return $company->users()
            ->whereExists(fn (Builder $query) => $query
                ->from($tables['model_has_roles'])
                ->join($tables['roles'], $tables['roles'].'.id', '=', $tables['model_has_roles'].'.role_id')
                ->whereColumn($tables['model_has_roles'].'.'.$columns['model_morph_key'], 'users.id')
                ->where($tables['model_has_roles'].'.model_type', (new User)->getMorphClass())
                ->where($tables['model_has_roles'].'.'.$columns['team_foreign_key'], $company->getKey())
                ->whereIn($tables['roles'].'.name', $roles))
            ->get();
    }
}

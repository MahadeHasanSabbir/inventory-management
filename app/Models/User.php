<?php

namespace App\Models;

use App\Billing\PlanLimits;
use App\Enums\CompanyRole;
use Database\Factories\UserFactory;
use Filament\Auth\MultiFactor\App\Concerns\InteractsWithAppAuthentication;
use Filament\Auth\MultiFactor\App\Concerns\InteractsWithAppAuthenticationRecovery;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthentication;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthenticationRecovery;
use Filament\Auth\MultiFactor\Email\Concerns\InteractsWithEmailAuthentication;
use Filament\Auth\MultiFactor\Email\Contracts\HasEmailAuthentication;
use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasDefaultTenant;
use Filament\Models\Contracts\HasTenants;
use Filament\Panel;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Spatie\Permission\Traits\HasRoles;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property string|null $locale
 * @property bool $is_super_admin
 * @property int|null $last_company_id
 */
#[Fillable(['name', 'email', 'password', 'locale'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements FilamentUser, HasAppAuthentication, HasAppAuthenticationRecovery, HasDefaultTenant, HasEmailAuthentication, HasLocalePreference, HasTenants, MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    use HasRoles;
    use InteractsWithAppAuthentication;
    use InteractsWithAppAuthenticationRecovery;
    use InteractsWithEmailAuthentication;

    /**
     * Role per company id, memoised for the request.
     *
     * @var array<int, CompanyRole|null>
     */
    private array $companyRoles = [];

    /**
     * Permission names per company id, memoised for the request.
     *
     * @var array<int, list<string>>
     */
    private array $companyPermissions = [];

    /**
     * Defaults matching the table, so freshly created models have every column.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'locale' => null,
        'is_super_admin' => false,
        'has_email_authentication' => false,
        'app_authentication_secret' => null,
        'app_authentication_recovery_codes' => null,
        'last_company_id' => null,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_super_admin' => 'boolean',
        ];
    }

    /**
     * @return BelongsToMany<Company, $this>
     */
    public function companies(): BelongsToMany
    {
        return $this->belongsToMany(Company::class)->withTimestamps();
    }

    /**
     * @return BelongsTo<Company, $this>
     */
    public function lastCompany(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'last_company_id');
    }

    /**
     * Language for notifications and mail sent to this user (null: the app default).
     */
    public function preferredLocale(): ?string
    {
        return $this->locale;
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return match ($panel->getId()) {
            'admin' => $this->is_super_admin,
            'app' => true,
            default => false,
        };
    }

    /**
     * @return Collection<int, Company>
     */
    public function getTenants(Panel $panel): Collection
    {
        return $this->companies()->whereNull('suspended_at')->orderBy('name')->get();
    }

    public function canAccessTenant(Model $tenant): bool
    {
        return $tenant instanceof Company
            && ! $tenant->isSuspended()
            && $this->belongsToCompany($tenant);
    }

    public function getDefaultTenant(Panel $panel): ?Model
    {
        $last = $this->lastCompany;

        return $last !== null && $this->canAccessTenant($last) ? $last : null;
    }

    public function belongsToCompany(Company $company): bool
    {
        return $this->companies()->whereKey($company->getKey())->exists();
    }

    /**
     * The user's role in a company, regardless of the current permission team.
     */
    public function roleIn(Company $company): ?CompanyRole
    {
        $companyId = (int) $company->getKey();

        if (array_key_exists($companyId, $this->companyRoles)) {
            return $this->companyRoles[$companyId];
        }

        $tables = config('permission.table_names');
        $columns = config('permission.column_names');

        $name = DB::table($tables['model_has_roles'])
            ->join($tables['roles'], $tables['roles'].'.id', '=', $tables['model_has_roles'].'.role_id')
            ->where($tables['model_has_roles'].'.model_type', $this->getMorphClass())
            ->where($tables['model_has_roles'].'.'.$columns['model_morph_key'], $this->getKey())
            ->where($tables['model_has_roles'].'.'.$columns['team_foreign_key'], $companyId)
            ->value($tables['roles'].'.name');

        return $this->companyRoles[$companyId] = is_string($name) ? CompanyRole::tryFrom($name) : null;
    }

    /**
     * Check a permission in a specific company, independent of the current permission team.
     */
    public function hasCompanyPermission(Company $company, string $permission): bool
    {
        return in_array($permission, $this->permissionsIn($company), true);
    }

    /**
     * Permission names the user's role grants in a company (as far as its
     * plan and billing state allow), memoised for the request (policies run once per table row). Read from spatie's cached
     * permission and role map, so no query after the first.
     *
     * @return list<string>
     */
    public function permissionsIn(Company $company): array
    {
        $companyId = (int) $company->getKey();

        if (array_key_exists($companyId, $this->companyPermissions)) {
            return $this->companyPermissions[$companyId];
        }

        $role = $this->roleIn($company);

        if ($role === null) {
            return $this->companyPermissions[$companyId] = [];
        }

        /** @var list<string> $names */
        $names = app(PermissionRegistrar::class)
            ->getPermissions(['guard_name' => 'web'])
            ->filter(fn (Model $permission): bool => $permission instanceof Permission && $permission->roles->contains('name', $role->value))
            ->pluck('name')
            ->values()
            ->all();

        // Less what the company's plan or unpaid bill withholds.
        return $this->companyPermissions[$companyId] = PlanLimits::filterPermissions($company, $names);
    }

    /**
     * Give the user exactly one role in a company (null removes their role there).
     */
    public function assignRoleIn(Company $company, ?CompanyRole $role): void
    {
        $previousTeam = getPermissionsTeamId();
        setPermissionsTeamId($company->getKey());

        try {
            $this->unsetRelation('roles')->unsetRelation('permissions');
            $this->syncRoles($role === null ? [] : [$role->value]);
        } finally {
            setPermissionsTeamId($previousTeam);
            $this->unsetRelation('roles')->unsetRelation('permissions');
            unset($this->companyRoles[(int) $company->getKey()], $this->companyPermissions[(int) $company->getKey()]);
        }
    }
}

<?php

use App\Enums\CompanyRole;
use App\Models\Company;
use App\Models\User;
use App\Support\Permissions\SyncPermissions;
use App\Support\Tenancy\CurrentCompany;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
| Feature tests run against the MySQL test database (see phpunit.xml),
| inside a transaction per test, with roles and permissions synced.
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->beforeEach(fn () => app(SyncPermissions::class)())
    ->in('Feature');

/*
| Helpers
*/

/**
 * A company with a member holding the given role. Returns [company, user].
 *
 * @return array{0: Company, 1: User}
 */
function companyWithMember(CompanyRole $role = CompanyRole::Owner, array $companyAttributes = []): array
{
    $user = User::factory()->create();
    $company = Company::factory()->create($companyAttributes);
    $company->addMember($user, $role);

    return [$company, $user];
}

/**
 * Make the company current for Eloquent scopes and permissions.
 */
function useCompany(?Company $company): void
{
    app(CurrentCompany::class)->set($company);
}

/**
 * Prepare Filament for Livewire tests of tenant panel pages.
 */
function inAppPanel(Company $company): void
{
    Filament::setCurrentPanel('app');
    Filament::setTenant($company);
    Filament::bootCurrentPanel();
    useCompany($company);
}

/**
 * Run a callback as another company (both our scope and Filament's tenant),
 * then switch back. For seeding "foreign" data inside panel tests: once the
 * panel is booted, Filament assigns its own tenant to new resource models.
 *
 * @template TReturn
 *
 * @param  Closure(): TReturn  $callback
 * @return TReturn
 */
function asCompany(Company $company, Closure $callback): mixed
{
    $previousCompany = app(CurrentCompany::class)->get();
    $previousTenant = Filament::getTenant();

    useCompany($company);
    Filament::setTenant($company, isQuiet: true);

    try {
        return $callback();
    } finally {
        useCompany($previousCompany);
        Filament::setTenant($previousTenant, isQuiet: true);
    }
}

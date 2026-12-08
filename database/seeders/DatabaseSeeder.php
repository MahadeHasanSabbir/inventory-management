<?php

namespace Database\Seeders;

use App\Enums\CompanyRole;
use App\Models\Company;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Forecasting\VariantMetricsRefresher;
use App\Support\Permissions\SyncPermissions;
use App\Support\Tenancy\CurrentCompany;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database. Model events stay on: companies rely on
     * them for their slug and billing gateway.
     */
    public function run(): void
    {
        app(SyncPermissions::class)();

        if (app()->isProduction()) {
            return;
        }

        // Local demo accounts. Every password is "password".
        User::factory()->superAdmin()->create([
            'name' => 'Platform Admin',
            'email' => 'admin@example.com',
        ]);

        $owner = User::factory()->create([
            'name' => 'Demo Owner',
            'email' => 'owner@example.com',
        ]);

        $cashier = User::factory()->create([
            'name' => 'Demo Cashier',
            'email' => 'cashier@example.com',
            'locale' => 'bn',
        ]);

        $company = Company::factory()->bangladesh()->create(['name' => 'Demo Traders']);
        $company->addMember($owner, CompanyRole::Owner);
        $company->addMember($cashier, CompanyRole::Cashier);

        app(CurrentCompany::class)->runAs($company, function () use ($owner, $cashier): void {
            $this->call(DemoCatalogSeeder::class);
            (new DemoInventorySeeder($owner))->run();
            (new DemoPurchasingSeeder($owner))->run();
            (new DemoSalesSeeder($owner))->run();
            (new DemoPosSeeder($cashier))->run();
            app(VariantMetricsRefresher::class)->refresh();
        });

        $acme = Company::factory()->create(['name' => 'Acme Global']);
        $acme->addMember($owner, CompanyRole::Owner);
        Warehouse::ensureDefaultFor($acme);
    }
}

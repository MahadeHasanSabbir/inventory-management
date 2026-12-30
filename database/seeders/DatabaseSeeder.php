<?php

namespace Database\Seeders;

use App\Enums\CompanyRole;
use App\Enums\LeadStatus;
use App\Models\Company;
use App\Models\Lead;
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
            $this->call(DemoApiSeeder::class);
            app(VariantMetricsRefresher::class)->refresh();
        });

        $acme = Company::factory()->create(['name' => 'Acme Global']);
        $acme->addMember($owner, CompanyRole::Owner);
        Warehouse::ensureDefaultFor($acme);

        // A shop API token for trying the API (docs, the Postman collection).
        // Shown once, like in the app: tokens are stored hashed.
        $token = $company->createToken('Demo shop', ['*'])->plainTextToken;
        $this->command?->info("Demo Traders API token: {$token}");

        $this->seedLeads();
    }

    private function seedLeads(): void
    {
        Lead::query()->create([
            'name' => 'Karim Uddin',
            'email' => 'karim@example.com',
            'company_name' => 'Karim Pharmacy',
            'phone' => '+8801700000000',
            'message' => 'আমাদের তিনটি শাখা আছে। ব্যাচ ও মেয়াদসহ ডেমো দেখতে চাই।',
            'locale' => 'bn',
        ]);

        Lead::query()->create([
            'name' => 'Jane Doe',
            'email' => 'jane@example.com',
            'company_name' => 'Northwind Retail',
            'message' => 'Can we import our existing product list from a spreadsheet?',
            'locale' => 'en',
            'status' => LeadStatus::Contacted,
        ]);
    }
}

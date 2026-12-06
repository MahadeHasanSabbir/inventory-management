<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Companies registered before warehouses existed get a default "Main
 * warehouse" (new companies get one at registration).
 */
return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        DB::table('companies')
            ->whereNotExists(fn ($query) => $query->select(DB::raw(1))->from('warehouses')->whereColumn('warehouses.company_id', 'companies.id'))
            ->orderBy('id')
            ->pluck('id')
            ->each(fn (int $companyId) => DB::table('warehouses')->insert([
                'company_id' => $companyId,
                'name' => 'Main warehouse',
                'code' => 'MAIN',
                'is_active' => true,
                'is_default' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]));
    }

    public function down(): void
    {
        // Data only; the warehouses table is dropped by its own migration.
    }
};

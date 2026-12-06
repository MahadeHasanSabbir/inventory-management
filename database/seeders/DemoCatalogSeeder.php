<?php

namespace Database\Seeders;

use App\Enums\TrackingMode;
use App\Models\Brand;
use App\Models\Category;
use App\Models\ExchangeRate;
use App\Models\Product;
use App\Models\TaxRate;
use App\Models\Unit;
use Illuminate\Database\Seeder;

/**
 * A small bilingual catalog for local review. Run inside a company context
 * (CurrentCompany::runAs); prices are in that company's base currency.
 */
class DemoCatalogSeeder extends Seeder
{
    public function run(): void
    {
        $pcs = Unit::query()->create(['name' => ['en' => 'Piece', 'bn' => 'পিস'], 'code' => 'pcs']);
        $kg = Unit::query()->create(['name' => ['en' => 'Kilogram', 'bn' => 'কেজি'], 'code' => 'kg', 'allows_decimal' => true]);

        $vat = TaxRate::query()->create(['name' => 'VAT', 'rate' => '15']);

        $groceries = Category::query()->create(['name' => ['en' => 'Groceries', 'bn' => 'মুদি'], 'position' => 1]);
        $rice = Category::query()->create(['name' => ['en' => 'Rice', 'bn' => 'চাল'], 'parent_id' => $groceries->id]);
        $beverages = Category::query()->create(['name' => ['en' => 'Beverages', 'bn' => 'পানীয়'], 'parent_id' => $groceries->id]);
        $electronics = Category::query()->create(['name' => ['en' => 'Electronics', 'bn' => 'ইলেকট্রনিক্স'], 'position' => 2]);

        $brand = Brand::query()->create(['name' => 'Demo Foods']);

        Product::query()->create([
            'name' => ['en' => 'Chinigura Rice', 'bn' => 'চিনিগুঁড়া চাল'],
            'category_id' => $rice->id,
            'brand_id' => $brand->id,
            'unit_id' => $kg->id,
            'tracking_mode' => TrackingMode::Batch,
        ])->variants()->create(['sku' => 'RICE-CHINI', 'barcode' => '2000000000015', 'price' => '160', 'cost' => '130', 'reorder_point' => '50']);

        $tea = Product::query()->create([
            'name' => ['en' => 'Black Tea', 'bn' => 'কালো চা'],
            'category_id' => $beverages->id,
            'brand_id' => $brand->id,
            'unit_id' => $pcs->id,
            'tax_rate_id' => $vat->id,
        ]);
        $tea->variants()->create(['sku' => 'TEA-200G', 'barcode' => '2000000000022', 'options' => ['Size' => '200 g'], 'price' => '120', 'cost' => '90']);
        $tea->variants()->create(['sku' => 'TEA-400G', 'barcode' => '2000000000039', 'options' => ['Size' => '400 g'], 'price' => '230', 'cost' => '170']);

        Product::query()->create([
            'name' => ['en' => 'Smartphone X1'],
            'category_id' => $electronics->id,
            'unit_id' => $pcs->id,
            'tax_rate_id' => $vat->id,
            'tracking_mode' => TrackingMode::Serial,
        ])->variants()->create(['sku' => 'PHONE-X1-BLK', 'options' => ['Color' => 'Black', 'Storage' => '128 GB'], 'price' => '18500', 'cost' => '15000', 'lead_time_days' => 14]);

        ExchangeRate::query()->create(['currency' => 'USD', 'rate' => '122', 'effective_on' => today()->subDays(7)->toDateString()]);
    }
}

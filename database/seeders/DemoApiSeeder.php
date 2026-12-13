<?php

namespace Database\Seeders;

use App\Actions\Sales\PlaceApiOrder;
use App\Http\Api\ApiExamples;
use App\Models\Customer;
use App\Models\ProductVariant;
use Illuminate\Database\Seeder;

/**
 * The API docs' example customer and order (see ApiExamples), made the way a
 * shop would through the API. Run inside the company context, after the other demo seeders.
 */
class DemoApiSeeder extends Seeder
{
    public function run(): void
    {
        Customer::query()->forceCreate(ApiExamples::CUSTOMER);

        $variant = ProductVariant::query()->where('sku', ApiExamples::VARIANT_SKU)->sole();

        app(PlaceApiOrder::class)(ApiExamples::orderFor($variant->id), ApiExamples::IDEMPOTENCY_KEY);
    }
}

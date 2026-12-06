<?php

namespace Database\Factories;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Support\Barcodes\InternalBarcode;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProductVariant>
 */
class ProductVariantFactory extends Factory
{
    public function definition(): array
    {
        return [
            'product_id' => Product::factory(),
            'sku' => strtoupper(fake()->unique()->bothify('SKU-####-??')),
            // Major units of the company's base currency.
            'price' => (string) fake()->numberBetween(100, 5000),
            'cost' => (string) fake()->numberBetween(50, 90),
        ];
    }

    public function withBarcode(): static
    {
        return $this->state(fn (): array => ['barcode' => InternalBarcode::generate()]);
    }
}

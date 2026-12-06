<?php

namespace Database\Factories;

use App\Enums\TrackingMode;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Product>
 */
class ProductFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => ['en' => ucfirst(fake()->words(3, true))],
            'tracking_mode' => TrackingMode::None,
        ];
    }

    public function tracking(TrackingMode $mode): static
    {
        return $this->state(['tracking_mode' => $mode]);
    }

    /**
     * Give the product variants (a simple product has one).
     */
    public function withVariants(int $count = 1): static
    {
        return $this->has(ProductVariant::factory()->count($count), 'variants');
    }
}

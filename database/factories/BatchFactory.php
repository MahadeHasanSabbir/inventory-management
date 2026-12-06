<?php

namespace Database\Factories;

use App\Models\Batch;
use App\Models\ProductVariant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Batch>
 */
class BatchFactory extends Factory
{
    public function definition(): array
    {
        return [
            'product_variant_id' => ProductVariant::factory(),
            'lot_number' => strtoupper(fake()->unique()->bothify('LOT-####')),
            'expires_on' => now()->addMonths(6)->toDateString(),
        ];
    }

    public function expiresOn(?string $date): static
    {
        return $this->state(['expires_on' => $date]);
    }
}

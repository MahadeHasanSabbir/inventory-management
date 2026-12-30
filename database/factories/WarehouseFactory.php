<?php

namespace Database\Factories;

use App\Models\Warehouse;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Warehouse>
 */
class WarehouseFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => ucfirst(fake()->unique()->word()).' store',
            'code' => strtoupper(fake()->unique()->bothify('W??#')),
        ];
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }
}

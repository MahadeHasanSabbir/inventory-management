<?php

namespace Database\Factories;

use App\Models\PosRegister;
use App\Models\Warehouse;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PosRegister>
 */
class PosRegisterFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => 'Till '.fake()->unique()->numberBetween(1, 999),
            'warehouse_id' => fn (): int => Warehouse::default()?->id ?? Warehouse::factory()->create()->id,
        ];
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }
}

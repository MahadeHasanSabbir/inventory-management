<?php

namespace Database\Factories;

use App\Models\Unit;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Unit>
 */
class UnitFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => ['en' => 'Piece', 'bn' => 'পিস'],
            'code' => fake()->unique()->lexify('u???'),
        ];
    }

    public function decimal(): static
    {
        return $this->state(['name' => ['en' => 'Kilogram', 'bn' => 'কেজি'], 'allows_decimal' => true]);
    }
}

<?php

namespace Database\Factories;

use App\Models\TaxRate;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TaxRate>
 */
class TaxRateFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => 'VAT '.fake()->unique()->numberBetween(1, 99),
            'rate' => '15.0000',
        ];
    }
}

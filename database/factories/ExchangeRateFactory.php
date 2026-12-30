<?php

namespace Database\Factories;

use App\Models\ExchangeRate;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ExchangeRate>
 */
class ExchangeRateFactory extends Factory
{
    public function definition(): array
    {
        return [
            'currency' => 'EUR',
            'rate' => '1.1000000000',
            'effective_on' => today()->toDateString(),
        ];
    }
}

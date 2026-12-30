<?php

namespace Database\Factories;

use App\Models\Supplier;
use App\Support\Tenancy\CurrentCompany;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Supplier>
 */
class SupplierFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->company(),
            'code' => strtoupper(fake()->unique()->bothify('SUP-###')),
            'email' => fake()->safeEmail(),
            'phone' => fake()->phoneNumber(),
            // The current company's base currency, like most local suppliers.
            'currency' => fn (): string => app(CurrentCompany::class)->get()->base_currency ?? 'USD',
            'lead_time_days' => 7,
        ];
    }

    public function currency(string $currency): static
    {
        return $this->state(['currency' => $currency]);
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }
}

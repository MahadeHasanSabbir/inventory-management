<?php

namespace Database\Factories;

use App\Models\Customer;
use App\Support\Tenancy\CurrentCompany;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Customer>
 */
class CustomerFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->name(),
            'code' => strtoupper(fake()->unique()->bothify('CUS-###')),
            'email' => fake()->safeEmail(),
            'phone' => fake()->phoneNumber(),
            // The current company's base currency, like most local customers.
            'currency' => fn (): string => app(CurrentCompany::class)->get()->base_currency ?? 'USD',
        ];
    }

    public function currency(string $currency): static
    {
        return $this->state(['currency' => $currency]);
    }

    public function terms(int $days): static
    {
        return $this->state(['payment_terms_days' => $days]);
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }
}

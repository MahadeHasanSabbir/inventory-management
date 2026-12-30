<?php

namespace Database\Factories;

use App\Enums\CompanyRole;
use App\Models\Company;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Company>
 */
class CompanyFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->company(),
            'country' => 'US',
            'base_currency' => 'USD',
            'timezone' => 'UTC',
            'default_locale' => 'en',
        ];
    }

    public function bangladesh(): static
    {
        return $this->state([
            'country' => 'BD',
            'base_currency' => 'BDT',
            'timezone' => 'Asia/Dhaka',
            'default_locale' => 'bn',
        ]);
    }

    public function suspended(): static
    {
        return $this->state(['suspended_at' => now()]);
    }

    /**
     * Attach a user with the given role after creating.
     */
    public function withMember(User $user, CompanyRole $role = CompanyRole::Owner): static
    {
        return $this->afterCreating(fn (Company $company) => $company->addMember($user, $role));
    }
}

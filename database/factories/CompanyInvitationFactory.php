<?php

namespace Database\Factories;

use App\Enums\CompanyRole;
use App\Models\CompanyInvitation;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Needs a current company (or an explicit company_id) like any tenant model.
 *
 * @extends Factory<CompanyInvitation>
 */
class CompanyInvitationFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'email' => fake()->unique()->safeEmail(),
            'role' => CompanyRole::Staff,
            'expires_at' => now()->addDays(CompanyInvitation::VALID_DAYS),
        ];
    }

    public function configure(): static
    {
        return $this->afterMaking(function (CompanyInvitation $invitation): void {
            if (blank($invitation->token_hash)) {
                $invitation->refreshToken();
            }
        });
    }

    public function expired(): static
    {
        return $this->afterMaking(fn (CompanyInvitation $invitation) => $invitation->expires_at = now()->subMinute());
    }
}

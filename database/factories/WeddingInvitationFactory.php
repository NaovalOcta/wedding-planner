<?php

namespace Database\Factories;

use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingInvitation;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<WeddingInvitation>
 */
class WeddingInvitationFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'wedding_id' => Wedding::factory(),
            'invited_user_id' => User::factory(),
            'invited_by_user_id' => User::factory(),
            'code_hash' => hash('sha256', Str::random(64)),
            'expires_at' => now()->addMinutes((int) config('wedding-membership.invitation_lifetime_minutes')),
            'accepted_at' => null,
            'revoked_at' => null,
        ];
    }

    /**
     * Indicate that the invitation is expired.
     */
    public function expired(): static
    {
        return $this->state(fn (array $attributes): array => [
            'expires_at' => now()->subSecond(),
        ]);
    }

    /**
     * Indicate that the invitation was accepted.
     */
    public function accepted(): static
    {
        return $this->state(fn (array $attributes): array => [
            'accepted_at' => now(),
        ]);
    }

    /**
     * Indicate that the invitation was revoked.
     */
    public function revoked(): static
    {
        return $this->state(fn (array $attributes): array => [
            'revoked_at' => now(),
        ]);
    }
}

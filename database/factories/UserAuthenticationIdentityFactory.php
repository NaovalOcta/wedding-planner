<?php

namespace Database\Factories;

use App\Models\User;
use App\Models\UserAuthenticationIdentity;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<UserAuthenticationIdentity>
 */
class UserAuthenticationIdentityFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'provider' => 'google',
            'provider_user_id' => fake()->unique()->uuid(),
            'provider_email' => null,
        ];
    }

    /**
     * Indicate that the identity carries verified provider email metadata.
     */
    public function providerEmail(?string $email = null): static
    {
        return $this->state(fn (array $attributes): array => [
            'provider_email' => $email ?? fake()->unique()->safeEmail(),
        ]);
    }
}

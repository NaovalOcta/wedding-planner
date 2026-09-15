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
        ];
    }
}

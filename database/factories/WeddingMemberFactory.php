<?php

namespace Database\Factories;

use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<WeddingMember>
 */
class WeddingMemberFactory extends Factory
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
            'wedding_id' => Wedding::factory(),
            'role' => 'member',
        ];
    }

    /**
     * Indicate that the membership has the owner role.
     */
    public function owner(): static
    {
        return $this->state(fn (array $attributes): array => [
            'role' => 'owner',
        ]);
    }
}

<?php

namespace Database\Factories;

use App\Models\Wedding;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Wedding>
 */
class WeddingFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $weddingDate = fake()->dateTimeBetween('+1 month', '+2 years')->format('Y-m-d');

        return [
            'wedding_name' => fake()->lastName().' and '.fake()->lastName().' Wedding',
            'bride_name' => fake()->firstNameFemale(),
            'groom_name' => fake()->firstNameMale(),
            'wedding_date' => $weddingDate,
            'wedding_end_date' => $weddingDate,
            'description' => fake()->optional()->paragraph(),
            'status' => fake()->optional()->randomElement(['draft', 'planned']),
            'rsvp_deadline_days_before' => fake()->numberBetween(1, 30),
            'onboarding_status' => fake()->randomElement(['not_started', 'in_progress']),
            'initial_guest_count' => fake()->optional()->numberBetween(1, 1_000),
            'venue' => fake()->company(),
            'address' => fake()->streetAddress(),
            'city' => fake()->city(),
        ];
    }
}

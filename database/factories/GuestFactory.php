<?php

namespace Database\Factories;

use App\Actions\Guests\NormalizeIndonesianPhone;
use App\Models\Guest;
use App\Models\Wedding;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Guest>
 */
class GuestFactory extends Factory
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
            'name' => fake()->name(),
            'created_at' => now(),
        ];
    }

    public function removed(): static
    {
        return $this->state(fn (): array => ['removed_at' => now(), 'removal_reason_code' => 'NOT_RECOGNIZED', 'moderation_version' => 1]);
    }

    public function verified(string $phoneNumber = '+6281234567890'): static
    {
        return $this->state(fn (): array => [
            'phone_number' => $phoneNumber,
            'phone_normalized' => app(NormalizeIndonesianPhone::class)->handle($phoneNumber),
            'phone_verified_at' => now(),
        ]);
    }

    public function awaitingReconfirmation(): static
    {
        return $this->state(fn (): array => ['requires_reconfirmation' => true, 'moderation_version' => 2]);
    }
}

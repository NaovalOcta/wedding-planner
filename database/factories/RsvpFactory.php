<?php

namespace Database\Factories;

use App\Models\Guest;
use App\Models\Rsvp;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Rsvp>
 */
class RsvpFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'guest_id' => Guest::factory(),
            'attendance_status' => 'hadir',
            'change_count' => 0,
            'pax_confirmed' => 2,
            'responded_at' => now(),
            'confirmed_at' => now(),
        ];
    }
}
